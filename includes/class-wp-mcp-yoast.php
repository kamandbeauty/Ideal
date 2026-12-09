<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Expose only reviewed official Yoast abilities. Core enforces their native permissions. */
final class WP_MCP_Yoast {
	private static function abilities() {
		$out = array();
		if ( ! defined( 'WPSEO_VERSION' ) || ! function_exists( 'wp_get_abilities' ) ) {
			return $out;
		}
		$read  = array( 'get-post-seo-data', 'get-term-seo-data', 'get-archive-and-special-page-seo-settings', 'get-author-seo-data', 'get-seo-scores', 'get-readability-scores', 'get-inclusive-language-scores', 'get-blocked-bots' );
		$write = array( 'update-post-seo-data', 'update-term-seo-data', 'update-archive-and-special-page-seo-settings', 'update-author-seo-data', 'update-author-schema', 'update-site-representation', 'set-xml-sitemap-status', 'set-open-graph-status', 'set-x-card-status', 'set-schema-framework-status', 'set-schema-aggregation-endpoint-status', 'set-llms-txt-status', 'set-blocked-bots' );
		foreach ( wp_get_abilities() as $key => $ability ) {
			if ( strpos( $key, 'yoast-seo/' ) !== 0 ) {
				continue;
			}
			$slug = substr( $key, 10 );
			if ( ! in_array( $slug, $read, true ) && ! in_array( $slug, $write, true ) ) {
				continue;
			}
			$schema = $ability->get_input_schema();
			if ( $schema && ( ! is_array( $schema ) || ( $schema['type'] ?? '' ) !== 'object' ) ) {
				continue;
			}
			$name         = 'yoast_' . str_replace( '-', '_', $slug );
			$out[ $name ] = array(
				'ability'  => $ability,
				'read'     => in_array( $slug, $read, true ),
				'schema'   => $schema ?: array( 'type' => 'object' ),
				'no_input' => ! $schema,
			);
		}
		return $out;
	}
	private static function fields() {
		return array(
			'seo_title'           => 'title',
			'meta_description'    => 'metadesc',
			'focus_keyphrase'     => 'focuskw',
			'og_title'            => 'opengraph-title',
			'og_description'      => 'opengraph-description',
			'twitter_title'       => 'twitter-title',
			'twitter_description' => 'twitter-description',
			'schema_page_type'    => 'schema_page_type',
			'schema_article_type' => 'schema_article_type',
		);}
	/** Read actual Yoast editor type options, never invent a Schema enum. */
	private static function schema_choices( $p ) {
		$callback = array( 'WPSEO_Meta', 'get_meta_field_defs' );
		if ( ! is_callable( $callback ) ) {
			return array();
		}
		$defs = call_user_func( $callback, 'schema', $p->post_type );
		$out  = array();
		if ( ! is_array( $defs ) ) {
			return $out;
		}
		foreach ( array( 'schema_page_type', 'schema_article_type' ) as $k ) {
			$opts = $defs[ $k ]['options'] ?? null;
			if ( ! is_array( $opts ) ) {
				continue;
			}
			$out[ $k ] = array_values(
				array_filter(
					array_keys( $opts ),
					function ( $v ) {
						return is_string( $v ) && preg_match( '/^[A-Za-z][A-Za-z0-9]{0,80}$/D', $v );
					}
				)
			);
		}
		return $out;
	}
	private static function supported_fields( $p ) {
		$registered = get_registered_meta_keys( 'post', $p->post_type );
		$global     = get_registered_meta_keys( 'post' );
		$map        = self::abilities();
		$native     = $map['yoast_update_post_seo_data']['schema']['properties'] ?? array();
		$pt         = get_post_type_object( $p->post_type );
		$rest       = $pt && $pt->show_in_rest && post_type_supports( $p->post_type, 'custom-fields' );
		$out        = array();
		$choices    = self::schema_choices( $p );
		foreach ( self::fields() as $k => $v ) {
			$key       = '_yoast_wpseo_' . $v;
			$reg       = $registered[ $key ] ?? $global[ $key ] ?? null;
			$n         = array(
				'og_title'       => 'open_graph_title',
				'og_description' => 'open_graph_description',
			)[ $k ] ?? $k;
			$is_schema = in_array( $k, array( 'schema_page_type', 'schema_article_type' ), true );
			$out[ $k ] = array(
				'rest'   => ( ! $is_schema || ! empty( $choices[ $k ] ) ) && $rest && $reg && ! empty( $reg['show_in_rest'] ) && current_user_can( 'edit_post_meta', $p->ID, $key ),
				'native' => isset( $native[ $n ] ),
			);
			if ( $is_schema ) {
				$out[ $k ]['allowed_types'] = $choices[ $k ] ?? array();
			}
		}
		return $out;
	}
	private static function term_fields() {
		return array(
			'seo_title'           => 'wpseo_title',
			'meta_description'    => 'wpseo_desc',
			'focus_keyphrase'     => 'wpseo_focuskw',
			'og_title'            => 'wpseo_opengraph-title',
			'og_description'      => 'wpseo_opengraph-description',
			'twitter_title'       => 'wpseo_twitter-title',
			'twitter_description' => 'wpseo_twitter-description',
		);
	}
	private static function term_supported() {
		return defined( 'WPSEO_VERSION' ) && is_callable( array( 'WPSEO_Taxonomy_Meta', 'get_term_meta' ) ) && is_callable( array( 'WPSEO_Taxonomy_Meta', 'set_values' ) );
	}
	private static function term( $a ) {
		if ( ! self::term_supported() ) {
			throw new Exception( 'Installed Yoast taxonomy metadata adapter unavailable.' );
		}
		$tax = $a['taxonomy'];
		$obj = get_taxonomy( $tax );
		$t   = get_term( (int) $a['term_id'], $tax );
		if ( ! in_array( $tax, array( 'category', 'post_tag', 'product_cat', 'product_tag' ), true ) || ! $obj || ! $obj->public || ! $t || is_wp_error( $t ) || ! current_user_can( $obj->cap->edit_terms ) || ! current_user_can( 'edit_term', $t->term_id ) || ( ! current_user_can( 'wpseo_edit_advanced_metadata' ) && ! current_user_can( 'manage_options' ) ) ) {
			throw new Exception( 'Editable public category or tag required.' );
		}
		return $t;
	}
	private static function term_state( $t ) {
		$callback = array( 'WPSEO_Taxonomy_Meta', 'get_term_meta' );
		if ( ! is_callable( $callback ) ) {
			throw new Exception( 'Native taxonomy metadata unavailable.' );
		}
		$all = call_user_func( $callback, (int) $t->term_id, $t->taxonomy );
		if ( ! is_array( $all ) ) {
			throw new Exception( 'Native taxonomy metadata unavailable.' );
		}
		$url = get_term_link( $t );$r = array(
			'term_id'          => (int) $t->term_id,
			'taxonomy'         => $t->taxonomy,
			'name'             => $t->name,
			'url'              => is_wp_error( $url ) ? null : $url,
			'fields'           => array(),
			'supported_fields' => array(),
		);
		foreach ( self::term_fields() as $k => $key ) {
			$r['supported_fields'][ $k ] = array_key_exists( $key, $all ) && is_string( $all[ $key ] );
			if ( $r['supported_fields'][ $k ] ) {
				$r['fields'][ $k ] = $all[ $key ];
			}
		}
		ksort( $all );
		$r['sha256'] = hash( 'sha256', wp_json_encode( array( $t->term_id, $t->taxonomy, $t->name, $t->slug, $t->description, $t->parent, $all ) ) );
		return array( $r, $all );
	}
	private static function term_apply( $a ) {
		// Yoast stores term metadata in a shared option. Serialize MCP term
		// changes across all terms, not just across one term ID.
		$lock = 'wp_mcp_yoast_taxonomy_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Another taxonomy SEO operation is running.' );
		}
		try {
			$t                  = self::term( $a );
			list($before, $raw) = self::term_state( $t );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Category or SEO data changed; read again.' );
			}
			if ( empty( $a['fields'] ) || ! is_array( $a['fields'] ) ) {
				throw new Exception( 'Provide ordinary SEO fields.' );
			}
			$patch    = $raw;
			$status   = array();
			$expected = array();
			foreach ( $a['fields'] as $k => $v ) {
				$key = self::term_fields()[ $k ] ?? null;
				if ( ! $key || ! is_string( $v ) || strlen( $v ) > 2000 ) {
					throw new Exception( 'Invalid term SEO field.' );
				}
				if ( empty( $before['supported_fields'][ $k ] ) ) {
					$status[ $k ] = 'unsupported';
					continue;}
				$expected[ $k ] = sanitize_text_field( $v );
				$patch[ $key ]  = $expected[ $k ];
			}
			// Native Yoast validation can reset omitted canonical values.
			// Pass the complete prior native state with only allowlisted edits.
			$error = false;
			if ( $patch !== $raw ) {
				try {
					$callback = array( 'WPSEO_Taxonomy_Meta', 'set_values' );
					if ( ! is_callable( $callback ) ) {
						throw new Exception( 'Installed Yoast taxonomy metadata adapter unavailable.' );
					}
					call_user_func( $callback, (int) $t->term_id, $t->taxonomy, $patch );
				} catch ( Throwable $e ) {
					$error = true;}
			}
			list($after, $actual) = self::term_state( self::term( $a ) );
			$undo                 = array();
			$unexpected           = array();
			foreach ( $expected as $k => $v ) {
				$status[ $k ] = $after['fields'][ $k ] === $v ? ( $before['fields'][ $k ] === $v ? 'unchanged' : 'verified' ) : 'readback_differs';
				if ( $after['fields'][ $k ] !== $before['fields'][ $k ] ) {
					$undo[ $k ] = $before['fields'][ $k ];
				}
			}
			$changed_keys = array_map(
				function ( $k ) {
					return self::term_fields()[ $k ];
				},
				array_keys( $expected )
			);
			foreach ( $raw as $k => $v ) {
				if ( ! in_array( $k, $changed_keys, true ) && ( $actual[ $k ] ?? null ) !== $v ) {
					$unexpected[] = $k;
				}
			}
			$out = array(
				'stored'                          => $after,
				'field_status'                    => $status,
				'undo_fields'                     => $undo,
				'undo_expected_sha256'            => $after['sha256'],
				'unexpected_native_field_changes' => $unexpected,
				'native_error_or_uncertain'       => $error || ! empty( $unexpected ),
				'audit'                           => array( 'inspection' => 'not_requested' ),
			);
			if ( ! empty( $a['audit_published'] ) ) {
				try {
					$out['audit'] = WP_MCP_SEO_Audit::dispatch(
						'wp_seo_term_output_audit',
						array(
							'term_id'  => $t->term_id,
							'taxonomy' => $t->taxonomy,
						)
					);} catch ( Throwable $e ) {
								$out['audit'] = array( 'inspection' => 'unavailable' );}
			}
				return $out;
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	public static function definitions() {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return array();
		}
		$p = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		foreach ( self::fields() as $k => $v ) {
			if ( ! in_array( $k, array( 'schema_page_type', 'schema_article_type' ), true ) ) {
				$p[ $k ] = array(
					'type'      => 'string',
					'maxLength' => 500,
				);
			}
		}
		$out   = array(
			array( 'yoast_status', 'Discover Yoast version, compatible native abilities and WordPress indexing configuration.', array( 'type' => 'object' ), true ),
			array(
				'yoast_get_basic_post_meta',
				'Read stored Yoast SEO metadata and actual field availability for the default SEO workflow.',
				array(
					'type'       => 'object',
					'properties' => array( 'id' => $p['id'] ),
					'required'   => array( 'id' ),
				),
				true,
			),
			array(
				'yoast_update_basic_post_meta',
				'Set basic SEO metadata via Yoast registered WordPress REST fields. Unsupported fields are rejected.',
				array(
					'type'       => 'object',
					'properties' => $p,
					'required'   => array( 'id' ),
				),
				false,
			),
		);
		$patch = array();foreach ( self::fields() as $k => $v ) {
			$patch[ $k ] = array(
				'type'      => 'string',
				'maxLength' => 500,
			);
		}
		$out[] = array(
			'yoast_apply_page_seo',
			'Apply ordinary in-scope SEO and Schema metadata in one call using verified available Yoast REST or native abilities. Supply a fresh hash from yoast_get_basic_post_meta. Omitted fields and indexability stay unchanged. Returns per-field readback and optional published HTML audit.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'id'              => $p['id'],
					'expected_sha256' => array(
						'type'    => 'string',
						'pattern' => '^[a-f0-9]{64}$',
					),
					'fields'          => array(
						'type'                 => 'object',
						'properties'           => $patch,
						'additionalProperties' => false,
					),
					'audit_published' => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'id', 'expected_sha256', 'fields' ),
				'additionalProperties' => false,
			),
			false,
		);
		if ( self::term_supported() ) {
			$tp = array(
				'term_id'  => $p['id'],
				'taxonomy' => array(
					'type' => 'string',
					'enum' => array( 'category', 'post_tag', 'product_cat', 'product_tag' ),
				),
			);
			$tf = array();foreach ( self::term_fields() as $k => $v ) {
				$tf[ $k ] = array(
					'type'      => 'string',
					'maxLength' => 500,
				);
			}
			$out[] = array(
				'yoast_get_term_meta',
				'Read native Yoast SEO metadata, compatibility and hash for a public category/tag.',
				array(
					'type'                 => 'object',
					'properties'           => $tp,
					'required'             => array( 'term_id', 'taxonomy' ),
					'additionalProperties' => false,
				),
				true,
			);
			$out[] = array(
				'yoast_apply_term_seo',
				'Apply ordinary category/tag SEO fields through the installed Yoast taxonomy adapter, preserving unrelated values and verifying stored results.',
				array(
					'type'                 => 'object',
					'properties'           => array_merge(
						$tp,
						array(
							'expected_sha256' => array(
								'type'    => 'string',
								'pattern' => '^[a-f0-9]{64}$',
							),
							'fields'          => array(
								'type'                 => 'object',
								'properties'           => $tf,
								'additionalProperties' => false,
							),
							'audit_published' => array( 'type' => 'boolean' ),
						)
					),
					'required'             => array( 'term_id', 'taxonomy', 'expected_sha256', 'fields' ),
					'additionalProperties' => false,
				),
				false,
			);
		}
		foreach ( self::abilities() as $name => $a ) {
			$out[] = array( $name, $a['ability']->get_description(), $a['schema'], $a['read'] );
		}
		return $out;
	}
	public static function find( $name ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $name ) {
				return $d;
			}
		}
		return null;}
	private static function meta_read( $p ) {
		$out = array( 'id' => $p->ID );
		foreach ( self::fields() as $k => $v ) {
			$out[ $k ] = get_post_meta( $p->ID, '_yoast_wpseo_' . $v, true );
		}
		$out['sha256']                 = self::fingerprint( $p, $out );
		$out['supported_write_fields'] = self::supported_fields( $p );
		return $out;}
	private static function fingerprint( $p, $stored ) {
		$values = array();
		foreach ( self::fields() as $k => $v ) {
			$values[ $k ] = $stored[ $k ] ?? '';
		}
		return hash(
			'sha256',
			wp_json_encode(
				array(
					'id'       => (int) $p->ID,
					'modified' => $p->post_modified_gmt,
					'title'    => $p->post_title,
					'content'  => $p->post_content,
					'status'   => $p->post_status,
					'values'   => $values,
				)
			)
		);
	}
	private static function native_name( $k ) {
		return array(
			'og_title'       => 'open_graph_title',
			'og_description' => 'open_graph_description',
		)[ $k ] ?? $k;}
	private static function apply( $p, $a ) {
		$lock = 'wp_mcp_yoast_lock_' . $p->ID;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'SEO operation already running.' );
		}
		try {
			$p      = self::post( $p->ID );
			$before = self::meta_read( $p );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'SEO or content changed; read again.' );
			}
			if ( empty( $a['fields'] ) || ! is_array( $a['fields'] ) ) {
				throw new Exception( 'Supply at least one SEO field.' );
			}
			$rest      = array( 'id' => $p->ID );
			$native    = array( 'post_id' => $p->ID );
			$wanted    = array();
			$results   = array();
			$old       = array();
			$available = $before['supported_write_fields'];
			foreach ( $a['fields'] as $k => $v ) {
				if ( ! isset( $available[ $k ] ) || ! is_string( $v ) || strlen( $v ) > 2000 ) {
					throw new Exception( 'Unsupported SEO field.' );
				}
				$v = sanitize_text_field( $v );
				// Schema types must be simple registered names; prefer the
				// native ability for its validation of editor-accepted types.
				$is_schema = in_array( $k, array( 'schema_page_type', 'schema_article_type' ), true );
				if ( $is_schema && $v !== '' ) {
					if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9]{0,80}$/D', $v ) ) {
						throw new Exception( 'Invalid Schema type syntax.' );
					}
					if ( ! empty( $available[ $k ]['allowed_types'] ) && ! in_array( $v, $available[ $k ]['allowed_types'], true ) ) {
						throw new Exception( 'Schema type not accepted by installed Yoast editor.' );
					}
				}
				if ( (string) $before[ $k ] === $v ) {
					$results[ $k ] = 'unchanged';
					continue;}
				$wanted[ $k ] = $v;
				$old[ $k ]    = (string) $before[ $k ];
				if ( $available[ $k ]['rest'] ) {
					$rest[ $k ] = $v;
				} elseif ( $available[ $k ]['native'] ) {
					$native[ self::native_name( $k ) ] = $v;
				} else {
					$results[ $k ] = 'unsupported';
					unset( $wanted[ $k ], $old[ $k ] );}
			}
			$map = self::abilities();
			if ( count( $native ) > 1 ) {
				$valid = rest_validate_value_from_schema( $native, $map['yoast_update_post_seo_data']['schema'], 'input' );
				if ( is_wp_error( $valid ) ) {
					throw new Exception( 'Native SEO input does not match installed ability schema.' );
				}
			}
			$error = false;
			// Each native API can fail independently. Never automatically retry
			// uncertain writes, and report exact stored field values instead.
			if ( count( $native ) > 1 ) {
				try {
					$r = $map['yoast_update_post_seo_data']['ability']->execute( $native );
					if ( is_wp_error( $r ) ) {
						$error = true;
					}
				} catch ( Throwable $e ) {
					$error = true;}
			}
			if ( count( $rest ) > 1 && ! $error ) {
				try {
					self::meta_write( $p, $rest, true );} catch ( Throwable $e ) {
					$error = true;}
			}
			$actual = self::meta_read( self::post( $p->ID ) );
			foreach ( $wanted as $k => $v ) {
				$results[ $k ] = (string) $actual[ $k ] === $v ? 'verified' : ( (string) $actual[ $k ] === (string) $before[ $k ] ? 'not_applied' : 'readback_differs' );
			}
			$undo = array();
			foreach ( $old as $k => $v ) {
				if ( (string) $actual[ $k ] !== $v ) {
					$undo[ $k ] = $v;
				}
			}
			$out = array(
				'id'                         => $p->ID,
				'field_status'               => $results,
				'stored'                     => $actual,
				'undo_fields'                => $undo,
				'undo_expected_sha256'       => $actual['sha256'],
				'native_error_or_uncertain'  => $error,
				'indexability_not_requested' => true,
				'audit'                      => array( 'inspection' => 'not_requested' ),
			);
			if ( ! empty( $a['audit_published'] ) ) {
				if ( $p->post_status !== 'publish' || $p->post_password !== '' ) {
					$out['audit'] = array( 'inspection' => 'deferred_until_publication' );
				} else {
					try {
						$out['audit'] = WP_MCP_SEO_Audit::dispatch( 'wp_seo_output_audit', array( 'id' => $p->ID ) );} catch ( Throwable $e ) {
						$out['audit'] = array( 'inspection' => 'unavailable' );}
				}
			}
			return $out;
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	private static function post( $id ) {
		$p = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page', 'product' ), true ) || ! current_user_can( 'edit_post', $p->ID ) || ( ! current_user_can( 'wpseo_edit_advanced_metadata' ) && ! current_user_can( 'manage_options' ) ) ) {
			throw new Exception( 'Permission denied or unsupported post.' );
		}
		return $p;
	}
	private static function meta_write( $p, $a, $validated_schema = false ) {
		$registered = get_registered_meta_keys( 'post', $p->post_type );
		$global     = get_registered_meta_keys( 'post' );
		$meta       = array();
		foreach ( self::fields() as $k => $v ) {
			if ( array_key_exists( $k, $a ) ) {
				if ( in_array( $k, array( 'schema_page_type', 'schema_article_type' ), true ) ) {
					$choices = self::schema_choices( $p );
					if ( ! $validated_schema || empty( $choices[ $k ] ) || ( $a[ $k ] !== '' && ! in_array( $a[ $k ], $choices[ $k ], true ) ) ) {
						throw new Exception( 'Use yoast_apply_page_seo with an installed editor Schema type.' );
					}
				}
				$key = '_yoast_wpseo_' . $v;
				$reg = $registered[ $key ] ?? $global[ $key ] ?? null;
				if ( ! $reg || empty( $reg['show_in_rest'] ) ) {
					throw new Exception( 'This Yoast version does not expose ' . $key . ' for supported REST writes.' );
				}
				if ( ! current_user_can( 'edit_post_meta', $p->ID, $key ) ) {
					throw new Exception( 'Permission denied for SEO field.' );
				}
				$meta[ $key ] = sanitize_text_field( $a[ $k ] );
			}
		}
		if ( ! $meta ) {
			throw new Exception( 'Provide at least one SEO field.' );
		}
		$pt = get_post_type_object( $p->post_type );
		if ( ! $pt || ! $pt->show_in_rest ) {
			throw new Exception( 'Post type not exposed by REST.' );
		}
		$req = new WP_REST_Request( 'POST', '/' . ( $pt->rest_namespace ?: 'wp/v2' ) . '/' . ( $pt->rest_base ?: $p->post_type ) . '/' . $p->ID );
		$req->set_body_params( array( 'meta' => $meta ) );
		$res = rest_do_request( $req );
		if ( $res->is_error() ) {
			throw new Exception( 'Yoast REST update failed: ' . $res->as_error()->get_error_message() );
		}
		$actual = self::meta_read( $p );
		foreach ( self::fields() as $k => $v ) {
			if ( isset( $meta[ '_yoast_wpseo_' . $v ] ) && (string) $actual[ $k ] !== $meta[ '_yoast_wpseo_' . $v ] ) {
				throw new Exception( 'Yoast metadata readback differs; inspect stored values before retrying.' );
			}
		}
		return $actual;
	}
	public static function dispatch( $name, $a ) {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			throw new Exception( 'Yoast SEO unavailable.' );
		}
		if ( $name === 'yoast_status' ) {
			if ( ! current_user_can( 'wpseo_manage_options' ) && ! current_user_can( 'manage_options' ) ) {
				throw new Exception( 'Permission denied.' );
			}
			return array(
				'yoast_version'          => WPSEO_VERSION,
				'wordpress_version'      => get_bloginfo( 'version' ),
				'public_indexing'        => (bool) get_option( 'blog_public' ),
				'available_native_tools' => array_keys( self::abilities() ),
				'sitemap_candidate'      => home_url( '/sitemap_index.xml' ),
			);
		}
		if ( $name === 'yoast_get_term_meta' ) {
			return self::term_state( self::term( $a ) )[0];
		}
		if ( $name === 'yoast_apply_term_seo' ) {
			return self::term_apply( $a );
		}
		if ( $name === 'yoast_get_basic_post_meta' ) {
			return self::meta_read( self::post( $a['id'] ) );
		}
		if ( $name === 'yoast_apply_page_seo' ) {
			return self::apply( self::post( $a['id'] ), $a );
		}
		if ( $name === 'yoast_update_basic_post_meta' ) {
			return self::meta_write( self::post( $a['id'] ), $a );
		}
		$map = self::abilities();
		if ( ! isset( $map[ $name ] ) ) {
			throw new Exception( 'Yoast ability unavailable.' );
		}
		$item   = $map[ $name ];
		$result = $item['ability']->execute( $item['no_input'] ? null : $a );
		if ( is_wp_error( $result ) ) {
			throw new Exception( $result->get_error_message() );
		}
		return $result;
	}
}
