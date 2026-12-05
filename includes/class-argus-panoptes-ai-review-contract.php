<?php
/**
 * Provider-neutral AI review schema and evidence validation.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/class-argus-panoptes-content-evidence.php';

/** Validate structure locally even when the provider supports schema-constrained output. */
final class Argus_Panoptes_AI_Review_Contract {
	/**
	 * Build a closed JSON object schema.
	 *
	 * @param array $properties Object properties.
	 * @return array
	 */
	private static function object_schema( $properties ) {
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => array_keys( $properties ),
			'additionalProperties' => false,
		);
	}

	/** Return the shared JSON schema. */
	public static function schema() {
		$string    = array( 'type' => 'string' );
		$evidence  = self::object_schema(
			array(
				'source' => array(
					'type' => 'string',
					'enum' => array( 'title', 'excerpt', 'content_excerpt', 'headings', 'current_meta.title', 'current_meta.description', 'none' ),
				),
				'quote'  => $string,
			)
		);
		$rationale = self::object_schema(
			array(
				'reason'   => $string,
				'evidence' => $evidence,
			)
		);
		return self::object_schema(
			array(
				'assessment'  => array(
					'type' => 'string',
					'enum' => array( 'reviewed', 'no_change_needed', 'insufficient_evidence' ),
				),
				'score'       => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100,
				),
				'summary'     => $string,
				'issues'      => array(
					'type'  => 'array',
					'items' => self::object_schema(
						array(
							'severity'   => array(
								'type' => 'string',
								'enum' => array( 'notice', 'warning' ),
							),
							'rule_label' => $string,
							'message'    => $string,
							'action'     => $string,
							'priority'   => array(
								'type' => 'string',
								'enum' => array( 'low', 'medium', 'high' ),
							),
							'evidence'   => $evidence,
						)
					),
				),
				'suggestions' => self::object_schema(
					array(
						'title'       => $string,
						'description' => $string,
					)
				),
				'rationale'   => self::object_schema(
					array(
						'title'       => $rationale,
						'description' => $rationale,
					)
				),
			)
		);
	}

	/**
	 * Enforce the shared schema subset locally, including closed object keys.
	 *
	 * @param mixed $value Decoded value.
	 * @param array $schema Field schema.
	 * @return bool
	 */
	private static function matches_schema( $value, $schema ) {
		if ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
			return false;
		}
		switch ( $schema['type'] ) {
			case 'object':
				if ( ! is_array( $value ) || array_diff( array_keys( $value ), $schema['required'] ) || array_diff( $schema['required'], array_keys( $value ) ) ) {
					return false;
				}
				foreach ( $schema['properties'] as $key => $property ) {
					if ( ! self::matches_schema( $value[ $key ], $property ) ) {
						return false;
					}
				}
				return true;
			case 'array':
				if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
					return false;
				}
				foreach ( $value as $item ) {
					if ( ! self::matches_schema( $item, $schema['items'] ) ) {
						return false;
					}
				}
				return true;
			case 'integer':
				return is_int( $value ) && $value >= $schema['minimum'] && $value <= $schema['maximum'];
			case 'string':
				return is_string( $value );
		}
		return false;
	}

	/**
	 * Validate a bounded, plain-text field without truncating a proposed edit.
	 *
	 * @param mixed $value Field value.
	 * @param int   $limit Character limit.
	 * @param bool  $allow_empty Whether empty is allowed.
	 * @return bool
	 */
	private static function plain( $value, $limit, $allow_empty = false ) {
		return is_string( $value ) && ( $allow_empty || '' !== trim( $value ) ) && preg_match( '//u', $value )
			&& wp_strip_all_tags( $value ) === $value && Argus_Panoptes_Content_Evidence::length( $value ) <= $limit;
	}

	/**
	 * Require a quote to exist in exactly the supplied evidence field.
	 *
	 * @param mixed $evidence Evidence reference.
	 * @param array $content Submitted content, not fresh or unsent text.
	 * @return bool
	 */
	private static function evidence_matches( $evidence, $content ) {
		if ( ! is_array( $evidence ) || ! self::plain( $evidence['quote'] ?? null, 350 ) ) {
			return false;
		}
		$sources = array(
			'title'                    => $content['title'] ?? '',
			'excerpt'                  => $content['excerpt'] ?? '',
			'content_excerpt'          => $content['content_excerpt'] ?? '',
			'headings'                 => implode( ' ', $content['headings'] ?? array() ),
			'current_meta.title'       => $content['current_meta']['title'] ?? '',
			'current_meta.description' => $content['current_meta']['description'] ?? '',
		);
		$source  = $evidence['source'] ?? '';
		return isset( $sources[ $source ] ) && false !== strpos( Argus_Panoptes_Content_Evidence::text( $sources[ $source ] ), Argus_Panoptes_Content_Evidence::text( $evidence['quote'] ) );
	}

	/**
	 * Reject invented numeric, URL or email claims in metadata suggestions.
	 *
	 * This is a conservative mechanical check; human review still decides editorial truth.
	 *
	 * @param string $text Proposed metadata.
	 * @param array  $content Submitted evidence.
	 * @return bool
	 */
	private static function claims_supported( $text, $content ) {
		$source = implode( ' ', array( $content['title'] ?? '', $content['excerpt'] ?? '', $content['content_excerpt'] ?? '', implode( ' ', $content['headings'] ?? array() ), $content['current_meta']['title'] ?? '', $content['current_meta']['description'] ?? '' ) );
		preg_match_all( '#https?://[^\s]+|[\w.+-]+@[\w.-]+\.[a-z]+|\d+(?:[.,]\d+)*#iu', $text, $claims );
		foreach ( $claims[0] as $claim ) {
			if ( ! preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $claim, '/' ) . '(?![\p{L}\p{N}])/u', $source ) ) {
				return false;
			}
		}
		// A clear Greek/English language mismatch is rejected, not silently translated.
		if ( 'el' === ( $content['language'] ?? '' ) && ! preg_match( '/\p{Greek}/u', $text ) ) {
			return false;
		}
		if ( 'en' === ( $content['language'] ?? '' ) && preg_match( '/\p{Greek}/u', $text ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Validate structure, evidence, abstention and edit length before caching or suggesting.
	 *
	 * @param mixed $data Raw response or versioned normalized cache.
	 * @param array $payload Exact submitted payload.
	 * @return bool
	 */
	public static function valid( $data, $payload ) {
		$structural = $data;
		if ( is_array( $structural ) ) {
			unset( $structural['provider'], $structural['model'] );
			if ( 'insufficient_evidence' === ( $structural['assessment'] ?? '' ) && array_key_exists( 'score', $structural ) && null === $structural['score'] ) {
				$structural['score'] = 0;
			}
		}
		if ( ! self::matches_schema( $structural, self::schema() ) ) {
			return false;
		}
		if ( ! is_array( $data ) || ! in_array( $data['assessment'] ?? '', array( 'reviewed', 'no_change_needed', 'insufficient_evidence' ), true )
			|| ! self::plain( $data['summary'] ?? null, 1000 ) || ! is_array( $data['issues'] ?? null ) || count( $data['issues'] ) > 3
			|| ! is_array( $data['suggestions'] ?? null ) || ! is_array( $data['rationale'] ?? null ) ) {
			return false;
		}
		$abstain = 'insufficient_evidence' === $data['assessment'];
		if ( ! ( $abstain && null === ( $data['score'] ?? null ) ) && ( ! is_int( $data['score'] ?? null ) || $data['score'] < 0 || $data['score'] > 100 ) ) {
			return false;
		}
		$content = $payload['content'] ?? array();
		foreach ( $data['issues'] as $issue ) {
			if ( ! is_array( $issue ) || ! in_array( $issue['severity'] ?? '', array( 'notice', 'warning' ), true )
				|| ! in_array( $issue['priority'] ?? '', array( 'low', 'medium', 'high' ), true )
				|| ! self::plain( $issue['rule_label'] ?? null, 160 ) || ! self::plain( $issue['message'] ?? null, 1000 )
				|| ! self::plain( $issue['action'] ?? null, 500 ) || ! self::evidence_matches( $issue['evidence'] ?? null, $content ) ) {
				return false;
			}
		}
		foreach ( array(
			'title'       => 60,
			'description' => 155,
		) as $field => $limit ) {
			$value     = $data['suggestions'][ $field ] ?? null;
			$rationale = $data['rationale'][ $field ];
			if ( ! self::plain( $value, $limit, true ) ) {
				return false;
			}
			if ( '' !== trim( $value ) ) {
				if ( trim( $value ) === trim( (string) ( $content['current_meta'][ $field ] ?? '' ) ) || ! self::plain( $rationale['reason'] ?? null, 500 ) || ! self::evidence_matches( $rationale['evidence'] ?? null, $content ) || ! self::claims_supported( $value, $content ) ) {
					return false;
				}
			}
			if ( '' === trim( $value ) && ( '' !== $rationale['reason'] || 'none' !== $rationale['evidence']['source'] || '' !== $rationale['evidence']['quote'] ) ) {
				return false;
			}
		}
		if ( 'reviewed' !== $data['assessment'] && ( $data['issues'] || '' !== $data['suggestions']['title'] || '' !== $data['suggestions']['description'] ) ) {
			return false;
		}
		return true;
	}
}
