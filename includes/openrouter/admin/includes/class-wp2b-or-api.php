<?php
/**
 * Thin OpenRouter client used by the connection test.
 *
 * @package WP2BOR
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenRouter API helpers.
 */
class WP2BOR_API {

	const KEY_ENDPOINT = 'https://openrouter.ai/api/v1/key'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- OpenRouter is an explicit plugin feature.

	/**
	 * Verify an API key against OpenRouter.
	 *
	 * @param string $api_key Plain API key.
	 * @return array{ok:bool,status:int,message:string,data:array}
	 */
	public static function check_key( $api_key ) {
		$api_key = trim( (string) $api_key );

		if ( '' === $api_key ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'message' => __( 'No API key is stored.', 'cw-knowledge-base-and-ai-assistant' ),
				'data'    => array(),
			);
		}

		$response = wp_remote_get(
			self::KEY_ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'HTTP-Referer'  => home_url( '/' ),
					'X-Title'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'message' => $response->get_error_message(),
				'data'    => array(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();

		if ( 200 !== $status ) {
			$message = is_array( $body ) && ! empty( $body['error']['message'] )
				? (string) $body['error']['message']
				: sprintf(
					/* translators: %d: HTTP status code */
					__( 'OpenRouter returned HTTP %d.', 'cw-knowledge-base-and-ai-assistant' ),
					$status
				);

			return array(
				'ok'      => false,
				'status'  => $status,
				'message' => $message,
				'data'    => $data,
			);
		}

		$label = ! empty( $data['label'] ) ? (string) $data['label'] : __( 'valid key', 'cw-knowledge-base-and-ai-assistant' );
		$limit = isset( $data['limit'] ) && null !== $data['limit'] ? (string) $data['limit'] : __( 'unlimited', 'cw-knowledge-base-and-ai-assistant' );
		$usage = isset( $data['usage'] ) && null !== $data['usage'] ? (string) $data['usage'] : '0';

		if ( isset( $data['limit_remaining'] ) && null !== $data['limit_remaining'] ) {
			$remaining = '$' . number_format_i18n( (float) $data['limit_remaining'], 2 );
		} else {
			$remaining = __( 'unlimited', 'cw-knowledge-base-and-ai-assistant' );
		}

		return array(
			'ok'      => true,
			'status'  => $status,
			'message' => sprintf(
				/* translators: 1: key label, 2: usage, 3: limit, 4: remaining credit */
				__( 'Key verified: %1$s. Usage %2$s of %3$s. Remaining credit: %4$s.', 'cw-knowledge-base-and-ai-assistant' ),
				$label,
				$usage,
				$limit,
				$remaining
			),
			'data'    => $data,
		);
	}
}
