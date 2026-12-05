<?php
/**
 * Local site-admin logging helpers.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Write structured Panoptes logs into the local WordPress database.
 */
final class Argus_Panoptes_Logger {

	/**
	 * Write an informational log.
	 *
	 * @param string               $channel   Log channel.
	 * @param string               $event_key Event key.
	 * @param string               $message   Human message.
	 * @param array<string, mixed> $context   Structured context.
	 * @return int
	 */
	public static function info( $channel, $event_key, $message, $context = array() ) {
		return self::log( 'info', $channel, $event_key, $message, $context );
	}

	/**
	 * Write a warning log.
	 *
	 * @param string               $channel   Log channel.
	 * @param string               $event_key Event key.
	 * @param string               $message   Human message.
	 * @param array<string, mixed> $context   Structured context.
	 * @return int
	 */
	public static function warning( $channel, $event_key, $message, $context = array() ) {
		return self::log( 'warning', $channel, $event_key, $message, $context );
	}

	/**
	 * Write an error log.
	 *
	 * @param string               $channel   Log channel.
	 * @param string               $event_key Event key.
	 * @param string               $message   Human message.
	 * @param array<string, mixed> $context   Structured context.
	 * @return int
	 */
	public static function error( $channel, $event_key, $message, $context = array() ) {
		return self::log( 'error', $channel, $event_key, $message, $context );
	}

	/**
	 * Write one structured log entry.
	 *
	 * @param string               $level     Log level.
	 * @param string               $channel   Log channel.
	 * @param string               $event_key Event key.
	 * @param string               $message   Human message.
	 * @param array<string, mixed> $context   Structured context.
	 * @return int
	 */
	public static function log( $level, $channel, $event_key, $message, $context = array() ) {
		$context = is_array( $context ) ? $context : array();
		$context = self::sanitize_context( $context );

		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();

			if ( $current_user instanceof WP_User && $current_user->exists() ) {
				$context['actor'] = array(
					'id'    => (int) $current_user->ID,
					'login' => (string) $current_user->user_login,
				);
			}
		}

		return Argus_Panoptes_Data_Store::insert_log(
			array(
				'level'     => $level,
				'channel'   => $channel,
				'event_key' => $event_key,
				'message'   => self::sanitize_context_string( (string) $message ),
				'post_id'   => isset( $context['post_id'] ) ? (int) $context['post_id'] : 0,
				'scan_id'   => isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0,
				'provider'  => isset( $context['provider'] ) ? (string) $context['provider'] : '',
				'model'     => isset( $context['model'] ) ? (string) $context['model'] : '',
				'context'   => $context,
			)
		);
	}

	/**
	 * Sanitize and trim log context recursively.
	 *
	 * @param array<string, mixed> $context Raw context.
	 * @param int                  $depth   Remaining recursion depth.
	 * @return array<string, mixed>
	 */
	private static function sanitize_context( $context, $depth = 3 ) {
		$sanitized = array();

		if ( $depth <= 0 ) {
			return $sanitized;
		}

		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );

			if ( '' === $key ) {
				continue;
			}

			// Numeric token counts and the list of changed setting names hold no credentials.
			$is_safe = 'changed_keys' === $key || ( ( is_int( $value ) || is_float( $value ) ) && false !== strpos( $key, 'tokens' ) );

			if ( ! $is_safe && preg_match( '/(key|token|secret|authorization)/i', $key ) ) {
				$sanitized[ $key ] = '[redacted]';
				continue;
			}

			if ( is_array( $value ) ) {
				$sanitized[ $key ] = self::sanitize_context( $value, $depth - 1 );
				continue;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$sanitized[ $key ] = $value;
				continue;
			}

			if ( null === $value ) {
				$sanitized[ $key ] = '';
				continue;
			}

			$sanitized[ $key ] = self::sanitize_context_string( (string) $value );
		}

		return $sanitized;
	}

	/**
	 * Sanitize one string value for safe log storage.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	private static function sanitize_context_string( $value ) {
		// Redact known saved credentials even when a caller placed them in a generic message.
		if ( class_exists( 'Argus_Panoptes_Settings' ) ) {
			foreach ( array( 'chatgpt', 'gemini', 'claude' ) as $provider ) {
				$secret = Argus_Panoptes_Settings::get_provider_api_key( $provider );
				if ( '' !== $secret ) {
					$value = str_replace( array( $secret, rawurlencode( $secret ) ), '[redacted]', $value );
				}
			}
		}
		$value = preg_replace( '/(Bearer\s+)[^\s,;]+/i', '$1[redacted]', $value );
		$value = preg_replace( '/([?&](?:key|api_key|token|access_token)=)[^&#\s]+/i', '$1[redacted]', $value );
		$value = trim( wp_strip_all_tags( $value ) );

		if ( mb_strlen( $value ) > 300 ) {
			$value = mb_substr( $value, 0, 300 ) . '...';
		}

		return sanitize_text_field( $value );
	}
}
