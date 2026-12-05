<?php
/**
 * Durable, explicitly authorized AI batches with one page per worker invocation.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Persist source hashes, progress and reservations, never credentials/raw payloads. */
final class Argus_Panoptes_AI_Jobs {
	const HOOK   = 'argus_panoptes_ai_job_step';
	const ACTION = 'argus_panoptes_ai_jobs';
	const PREFIX = 'argus_panoptes_ai_job_';
	const ACTIVE = 'argus_panoptes_ai_job_active';

	/** Register cron, authenticated actions and the history panel. */
	public function register() {
		add_action( self::HOOK, array( $this, 'tick' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'argus_panoptes_history_jobs', array( $this, 'render' ) );
	}

	/** Render the separate AI batch workflow, without creating work. */
	public function render() {
		require ARGUS_PANOPTES_PATH . 'admin/views/ai-jobs.php';
	}

	/**
	 * Read an uncached job and its exact database representation for CAS.
	 *
	 * @param string $id Job ID.
	 * @return array
	 */
	private static function read( $id ) {
		global $wpdb;
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			return array();
		}
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::PREFIX . $id ) );
		$job = is_string( $raw ) ? maybe_unserialize( $raw ) : null;
		return is_array( $job ) && ( $job['id'] ?? '' ) === $id ? array(
			'raw' => $raw,
			'job' => $job,
		) : array();
	}

	/**
	 * Persist only if no other worker/control request changed the job.
	 *
	 * @param array $record Exact previous record.
	 * @param array $job Updated job.
	 * @return bool
	 */
	private static function save( $record, $job ) {
		global $wpdb;
		$job['updated'] = time();
		$ok             = 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", maybe_serialize( $job ), self::PREFIX . $job['id'], $record['raw'] ) );
		wp_cache_delete( self::PREFIX . $job['id'], 'options' );
		return $ok;
	}

	/** Hash current settings without persisting keys in job records. */
	private static function configuration() {
		Argus_Panoptes_Data_Store::refresh_settings();
		return hash_hmac(
			'sha256',
			wp_json_encode(
				array(
					'version' => defined( 'ARGUS_PANOPTES_VERSION' ) ? ARGUS_PANOPTES_VERSION : '',
					'options' => Argus_Panoptes_Settings::get_options(),
				)
			),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Recheck eligible public content and creator permissions without impersonation.
	 *
	 * @param int $id Post ID.
	 * @param int $user Creator ID.
	 * @return WP_Post|null
	 */
	private static function post( $id, $user ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password || ! in_array( $post->post_type, array_intersect( array( 'page', 'post', 'product' ), Argus_Panoptes_Settings::get_supported_analysis_post_types() ), true ) || ! user_can( $user, 'manage_options' ) || ! user_can( $user, 'edit_post', $id ) ) {
			return null;
		}
		$woo = new Argus_Panoptes_WooCommerce_Support();
		return $woo->is_core_store_page( $id, $post->post_type ) ? null : $post;
	}

	/**
	 * Prepare a bounded explicitly selected scope locally, without AI dispatch.
	 *
	 * @param int[] $ids Selected post IDs, maximum 200.
	 * @param int   $budget Job-wide outbound attempt ceiling, maximum 100.
	 * @param int   $retries Zero or one extra attempt per page.
	 * @return array|WP_Error
	 */
	public function preview( $ids, $budget, $retries ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_array( $ids ) || ! $ids || count( $ids ) > 200 || $budget < 1 || $budget > 100 || ! in_array( $retries, array( 0, 1 ), true ) ) {
			return new WP_Error( 'invalid_job', __( 'Select up to 200 pages, a request limit from 1 to 100 and at most one retry.', 'argus-seo' ) );
		}
		$analyst = new Argus_Panoptes_AI_Content_Analyst();
		$items   = array();
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			$post    = self::post( $id, get_current_user_id() );
			$payload = $post ? $analyst->preview_post( $post, 'review' ) : array();
			if ( ! $payload || ! $analyst->is_enabled() || ! empty( $payload['content']['current_meta']['unsupported'] ) ) {
				return new WP_Error( 'ineligible_job', __( 'A selected page or the saved AI configuration is unavailable. Review Settings and your selection.', 'argus-seo' ) );
			}
			$items[] = array(
				'id'       => $id,
				'source'   => hash( 'sha256', wp_json_encode( $payload ) ),
				'attempts' => 0,
				'state'    => 'pending',
				'due'      => 0,
			);
		}
		$options  = Argus_Panoptes_Settings::get_options();
		$provider = $options['ai_provider_route'];
		$data     = array(
			'items'         => $items,
			'budget'        => min( $budget, (int) $options['ai_analysis_item_limit'] ),
			'retries'       => $retries,
			'configuration' => self::configuration(),
			'user'          => get_current_user_id(),
			'provider'      => $provider,
			'model'         => $options[ 'ai_model_' . $provider ],
		);
		$ticket   = str_replace( '-', '', wp_generate_uuid4() );
		if ( ! set_transient( 'argus_ai_job_preview_' . get_current_user_id() . '_' . $ticket, $data, 15 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'job_storage', __( 'The batch preview could not be saved.', 'argus-seo' ) );
		}
		return array(
			'ticket'   => $ticket,
			'pages'    => count( $items ),
			'budget'   => $data['budget'],
			'retries'  => $retries,
			'provider' => $provider,
			'model'    => $data['model'],
		);
	}

	/**
	 * Create only from a user-bound preview with explicit background consent.
	 *
	 * @param string $ticket Preview ticket.
	 * @param bool   $consent Consent to this batch and retries.
	 * @return array|WP_Error
	 */
	public function create( $ticket, $consent ) {
		if ( true !== $consent || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'job_consent', __( 'Explicit consent to this background batch is required.', 'argus-seo' ) );
		}
		$guard = Argus_Panoptes_AI_Execution_Guard::acquire( true, 'manual', 1 );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		try {
			$key  = 'argus_ai_job_preview_' . get_current_user_id() . '_' . $ticket;
			$data = get_transient( $key );
			if ( ! is_array( $data ) || ! hash_equals( $data['configuration'], self::configuration() ) ) {
				return new WP_Error( 'job_stale', __( 'The preview expired or Settings changed. Prepare a new preview.', 'argus-seo' ) );
			}
			$active = self::read( (string) get_option( self::ACTIVE, '' ) );
			if ( $active && in_array( $active['job']['status'], array( 'queued', 'running', 'paused' ), true ) ) {
				return new WP_Error( 'job_active', __( 'Finish or cancel the current batch before starting another.', 'argus-seo' ) );
			}
			$id  = str_replace( '-', '', wp_generate_uuid4() );
			$job = $data + array(
				'id'            => $id,
				'cursor'        => 0,
				'attempts'      => 0,
				'status'        => 'queued',
				'reason'        => '',
				'worker'        => '',
				'expires'       => 0,
				'created'       => time(),
				'updated'       => time(),
				'consent_until' => time() + DAY_IN_SECONDS,
			);
			if ( ! add_option( self::PREFIX . $id, $job, '', false ) ) {
				return new WP_Error( 'job_storage', __( 'The batch could not be saved.', 'argus-seo' ) );
			}
			if ( ! update_option( self::ACTIVE, $id, false ) && get_option( self::ACTIVE ) !== $id ) {
				$record        = self::read( $id );
				$job['status'] = 'cancelled';
				$job['reason'] = 'job_storage';
				self::save( $record, $job );
				return new WP_Error( 'job_storage', __( 'The active batch could not be verified. No work was scheduled.', 'argus-seo' ) );
			}
			delete_transient( $key );
			$this->schedule( $id, 10 );
			return $this->status( $id );
		} finally {
			$guard->release();
		}
	}

	/**
	 * Validate cron authorization and atomically reserve before a real HTTP attempt.
	 *
	 * @param array $permit Job and owned worker IDs.
	 * @param bool  $reserve Whether to consume a persisted attempt.
	 * @return bool
	 */
	public static function permit( $permit, $reserve ) {
		$record = self::read( $permit['id'] ?? '' );
		if ( ! $record ) {
			return false;
		}
		$job = $record['job'];
		if ( 'running' !== $job['status'] || '' === $job['worker'] || ! hash_equals( $job['worker'], $permit['worker'] ?? '' ) || $job['expires'] <= time() || $job['consent_until'] <= time() || ! hash_equals( $job['configuration'], self::configuration() ) || ! self::post( $job['items'][ $job['cursor'] ]['id'], $job['user'] ) ) {
			return false;
		}
		if ( ! $reserve ) {
			return true;
		}
		$limit = min( $job['budget'], (int) Argus_Panoptes_Settings::get_option( 'ai_analysis_item_limit' ) );
		if ( $job['attempts'] >= $limit || $job['items'][ $job['cursor'] ]['attempts'] >= 1 + $job['retries'] ) {
			return false;
		}
		++$job['attempts'];
		++$job['items'][ $job['cursor'] ]['attempts'];
		return self::save( $record, $job );
	}

	/**
	 * Queue one invocation; no sleeps, loopbacks or unbounded worker loops.
	 *
	 * @param string $id Job ID.
	 * @param int    $delay Seconds before the next step.
	 */
	private function schedule( $id, $delay ) {
		if ( ! wp_next_scheduled( self::HOOK, array( $id ) ) ) {
			$scheduled = wp_schedule_single_event( time() + max( 10, $delay ), self::HOOK, array( $id ), true );
			if ( is_wp_error( $scheduled ) || false === $scheduled ) {
				$record = self::read( $id );
				if ( $record && in_array( $record['job']['status'], array( 'queued', 'running' ), true ) ) {
					$job           = $record['job'];
					$job['status'] = 'paused';
					$job['reason'] = 'cron_unavailable';
					self::save( $record, $job );
				}
			}
		}
	}

	/**
	 * Process exactly one page, preserving reservations on interruption.
	 *
	 * @param string $id Job ID.
	 */
	public function tick( $id ) {
		$record = self::read( $id );
		if ( ! $record ) {
			return;
		}
		$job = $record['job'];
		if ( ! in_array( $job['status'], array( 'queued', 'running' ), true ) || ( 'running' === $job['status'] && $job['expires'] > time() ) ) {
			return;
		}
		if ( $job['items'][ $job['cursor'] ]['due'] > time() ) {
			$this->schedule( $id, $job['items'][ $job['cursor'] ]['due'] - time() );
			return;
		}
		$job['worker']  = wp_generate_uuid4();
		$job['expires'] = time() + 300;
		$job['status']  = 'running';
		if ( ! self::save( $record, $job ) ) {
			return;
		}
		// A separate watchdog survives a PHP crash; reserved attempts are not refunded.
		wp_clear_scheduled_hook( self::HOOK, array( $id ) );
		$this->schedule( $id, 310 );
		$permit = array(
			'id'     => $id,
			'worker' => $job['worker'],
		);
		$guard  = Argus_Panoptes_AI_Execution_Guard::acquire( true, 'background', 1, $permit );
		$result = array();
		$reason = 'authorization_changed';
		$retry  = false;
		if ( ! is_wp_error( $guard ) ) {
			try {
				$post    = self::post( $job['items'][ $job['cursor'] ]['id'], $job['user'] );
				$analyst = new Argus_Panoptes_AI_Content_Analyst();
				$payload = $post ? $analyst->preview_post( $post, 'review' ) : array();
				if ( $payload && hash_equals( $job['items'][ $job['cursor'] ]['source'], hash( 'sha256', wp_json_encode( $payload ) ) ) ) {
					$result = $analyst->analyze_post(
						$post,
						array(
							'type'  => 'editor',
							'label' => 'Saved page',
						),
						array(
							'editor_task'           => 'review',
							'expected_payload_hash' => $job['items'][ $job['cursor'] ]['source'],
						),
						$guard
					);
					$reason = $analyst->get_last_error();
					$retry  = $analyst->is_retryable() && 'request_failed' === $reason;
				} else {
					$reason = 'input_changed';
				}
			} finally {
				$guard->release();
			}
		} else {
			$reason = $guard->get_error_code();
		}
		$record = self::read( $id );
		if ( ! $record || 'running' !== $record['job']['status'] || ! hash_equals( $job['worker'], $record['job']['worker'] ) ) {
			return;
		}
		$job  = $record['job'];
		$item = &$job['items'][ $job['cursor'] ];
		if ( $result ) {
			$item['state']  = 'cache_hit' === $reason ? 'cached' : 'reviewed';
			$item['review'] = $result;
			++$job['cursor'];
		} elseif ( in_array( $reason, array( 'argus_ai_busy', 'argus_ai_storage' ), true ) ) {
			$item['due'] = time() + 60;
		} elseif ( 'argus_ai_consent' === $reason || ! hash_equals( $job['configuration'], self::configuration() ) || $job['consent_until'] <= time() ) {
			$job['status'] = 'paused';
			$job['reason'] = 'authorization_changed';
		} elseif ( $retry && $item['attempts'] < 1 + $job['retries'] && $job['attempts'] < $job['budget'] ) {
			$item['due']   = time() + 60;
			$item['state'] = 'retry_wait';
		} elseif ( ! is_wp_error( $guard ) && 'argus_ai_limit' === $guard->get_error() && $job['attempts'] >= $job['budget'] ) {
			$job['status'] = 'budget_exhausted';
			$job['reason'] = 'attempt_limit';
		} else {
			$item['state']  = 'failed';
			$item['reason'] = in_array( $reason, array( 'input_changed', 'invalid_response', 'request_failed', 'selection_required', 'model_unavailable', 'metadata_unavailable' ), true ) ? $reason : 'review_unavailable';
			++$job['cursor'];
		}
		unset( $item );
		if ( 'running' === $job['status'] ) {
			$job['status'] = count( $job['items'] ) === $job['cursor'] ? 'completed' : 'queued';
		}
		$job['worker']  = '';
		$job['expires'] = 0;
		if ( self::save( $record, $job ) ) {
			wp_clear_scheduled_hook( self::HOOK, array( $id ) );
			if ( 'queued' === $job['status'] ) {
				$this->schedule( $id, max( 10, $job['items'][ $job['cursor'] ]['due'] - time() ) );
			}
		}
	}

	/**
	 * Pause, cancel or explicitly resume without resetting counters or scope.
	 *
	 * @param string $id Job ID.
	 * @param string $action Pause, cancel or resume.
	 * @param bool   $consent Fresh resume consent.
	 * @return array|WP_Error
	 */
	public function control( $id, $action, $consent = false ) {
		$record = self::read( $id );
		if ( ! current_user_can( 'manage_options' ) || ! $record || ! in_array( $record['job']['status'], array( 'queued', 'running', 'paused' ), true ) || ! in_array( $action, array( 'pause', 'cancel', 'resume' ), true ) ) {
			return new WP_Error( 'job_control', __( 'This batch cannot perform that action.', 'argus-seo' ) );
		}
		$job = $record['job'];
		if ( 'resume' === $action && ( 'paused' !== $job['status'] || true !== $consent || ! hash_equals( $job['configuration'], self::configuration() ) ) ) {
			return new WP_Error( 'job_resume', __( 'Resume requires consent and the original saved configuration. Changed settings require a new batch.', 'argus-seo' ) );
		}
		$job['status']  = 'resume' === $action ? 'queued' : ( 'pause' === $action ? 'paused' : 'cancelled' );
		$job['worker']  = '';
		$job['expires'] = 0;
		if ( 'resume' === $action ) {
			$job['consent_until'] = time() + DAY_IN_SECONDS;
		}
		if ( ! self::save( $record, $job ) ) {
			return new WP_Error( 'job_conflict', __( 'Batch state changed. Refresh before trying again.', 'argus-seo' ) );
		}
		wp_clear_scheduled_hook( self::HOOK, array( $id ) );
		if ( 'resume' === $action ) {
			$this->schedule( $id, 10 );
		}
		return $this->status( $id );
	}

	/**
	 * Return authorized report data, omitting worker tokens and source/configuration hashes.
	 *
	 * @param string $id Job ID.
	 * @return array|WP_Error
	 */
	public function status( $id ) {
		$record = self::read( $id );
		if ( ! current_user_can( 'manage_options' ) || ! $record ) {
			return new WP_Error( 'job_missing', __( 'The batch is unavailable.', 'argus-seo' ) );
		}
		$job = $record['job'];
		unset( $job['configuration'], $job['worker'] );
		foreach ( $job['items'] as &$item ) {
			unset( $item['source'] );
			if ( ! self::post( $item['id'], get_current_user_id() ) ) {
				unset( $item['review'] );
				continue;
			}
			$item['title']    = get_the_title( $item['id'] );
			$item['edit_url'] = current_user_can( 'edit_post', $item['id'] ) ? get_edit_post_link( $item['id'], '' ) : '';
		}
		return $job;
	}

	/** Stop pending work and revoke its consent when the plugin is deactivated. */
	public static function deactivate() {
		wp_unschedule_hook( self::HOOK );
		$record = self::read( (string) get_option( self::ACTIVE, '' ) );
		if ( $record && in_array( $record['job']['status'], array( 'queued', 'running', 'paused' ), true ) ) {
			$job                  = $record['job'];
			$job['status']        = 'paused';
			$job['reason']        = 'plugin_deactivated';
			$job['worker']        = '';
			$job['consent_until'] = 0;
			self::save( $record, $job );
		}
	}

	/** Return recent report IDs; polling never deserializes all historical reports. */
	public static function recent_ids() {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name != %s ORDER BY option_id DESC LIMIT 10", $wpdb->esc_like( self::PREFIX ) . '%', self::ACTIVE ) );
		return array_map(
			static function ( $name ) {
				return substr( $name, strlen( self::PREFIX ) );
			},
			$names
		);
	}

	/** Authenticated UI router. Status polling never starts or advances work. */
	public function handle_request() {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Administrator permission required.', 'argus-seo' ) ), 403 );
		}
		$step    = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$id      = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : (string) get_option( self::ACTIVE, '' );
		$consent = isset( $_POST['consent'] ) && '1' === $_POST['consent'];
		if ( 'preview' === $step ) {
			$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array();
			$result = $this->preview( $ids, isset( $_POST['budget'] ) ? absint( $_POST['budget'] ) : 1, isset( $_POST['retries'] ) ? absint( $_POST['retries'] ) : 0 );
		} elseif ( 'create' === $step ) {
			$result = $this->create( isset( $_POST['ticket'] ) ? sanitize_key( wp_unslash( $_POST['ticket'] ) ) : '', $consent );
		} elseif ( in_array( $step, array( 'pause', 'cancel', 'resume' ), true ) ) {
			$result = $this->control( $id, $step, $consent );
		} elseif ( 'tick' === $step ) {
			$this->tick( $id );
			$result = $this->status( $id );
		} else {
			$result = $this->status( $id );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}
		wp_send_json_success( $result );
	}
}
