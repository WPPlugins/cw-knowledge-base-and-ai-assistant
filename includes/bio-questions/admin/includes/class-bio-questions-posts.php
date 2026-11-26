<?php
/**
 * Create and remove posts from BIO questions.
 *
 * @package BIOQuestions
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin post meta lookups are intentional.

/**
 * Post generation for BIO Questions.
 */
class BIO_Questions_Posts {

	/**
	 * Meta key used to link a generated post to its question row.
	 */
	const META_KEY = '_bio_question_id';

	/**
	 * Guard against recursive publishing from save_post.
	 *
	 * @var bool
	 */
	private static $publishing = false;

	/**
	 * Generate draft posts from questions that do not have a generated post yet.
	 *
	 * @param int    $count Number of questions to process.
	 * @param string $mode  sequential|random.
	 * @return array{generated: int, skipped: int, errors: int}
	 */
	public static function generate( $count, $mode = 'sequential' ) {
		$count = max( 1, min( 200, (int) $count ) );
		$mode  = 'random' === $mode ? 'random' : 'sequential';
		$rows  = BIO_Questions_DB::get_questions();

		$result = array(
			'generated' => 0,
			'skipped'   => 0,
			'errors'    => 0,
		);

		$available = array();

		foreach ( $rows as $row ) {
			$question_id = isset( $row['id'] ) ? (int) $row['id'] : 0;

			if ( $question_id < 1 || self::post_exists_for_question( $question_id ) ) {
				$result['skipped']++;
				continue;
			}

			$available[] = $row;
		}

		if ( 'random' === $mode ) {
			shuffle( $available );
		}

		foreach ( $available as $row ) {
			if ( $result['generated'] >= $count ) {
				break;
			}

			$post_id = self::create_post( $row );

			if ( $post_id > 0 ) {
				$result['generated']++;
			} else {
				$result['errors']++;
			}
		}

		return $result;
	}

	/**
	 * Create one post for a question row.
	 *
	 * @param array<string, mixed> $row Question row.
	 * @return int Post ID, or 0 on failure.
	 */
	private static function create_post( $row ) {
		$question = isset( $row['question'] ) ? (string) $row['question'] : '';
		$category = isset( $row['category'] ) ? (string) $row['category'] : '';
		$tag      = isset( $row['tag'] ) ? (string) $row['tag'] : '';
		$id       = isset( $row['id'] ) ? (int) $row['id'] : 0;

		if ( '' === $question || '' === $category || $id < 1 ) {
			return 0;
		}

		$category_name = bio_questions_prefix() . $category;
		$category_id   = self::ensure_term( $category_name, 'category' );
		$tag_id        = '' !== $tag ? self::find_term( $tag, 'post_tag' ) : 0;

		if ( $category_id < 1 ) {
			return 0;
		}

		$post_id = wp_insert_post(
			array(
				'post_title'   => $question,
				'post_content' => '',
				'post_status'  => 'draft',
				'post_type'    => 'post',
			),
			true
		);

		if ( is_wp_error( $post_id ) || $post_id < 1 ) {
			return 0;
		}

		wp_set_post_terms( $post_id, array( $category_id ), 'category', false );

		if ( $tag_id > 0 ) {
			wp_set_post_terms( $post_id, array( $tag_id ), 'post_tag', false );
		}

		update_post_meta( $post_id, self::META_KEY, $id );

		return (int) $post_id;
	}

	/**
	 * Find an existing term without creating it.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy name.
	 * @return int Term ID, or 0 when the term does not exist.
	 */
	private static function find_term( $name, $taxonomy ) {
		$existing = term_exists( $name, $taxonomy );

		if ( is_array( $existing ) && isset( $existing['term_id'] ) ) {
			return (int) $existing['term_id'];
		}

		if ( is_int( $existing ) ) {
			return $existing;
		}

		return 0;
	}

	/**
	 * Return a term ID, creating the term when it does not exist.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy name.
	 * @return int Term ID, or 0 on failure.
	 */
	private static function ensure_term( $name, $taxonomy ) {
		$existing = term_exists( $name, $taxonomy );

		if ( is_array( $existing ) && isset( $existing['term_id'] ) ) {
			return (int) $existing['term_id'];
		}

		if ( is_int( $existing ) ) {
			return $existing;
		}

		$created = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug' => sanitize_title( $name ),
			)
		);

		if ( is_wp_error( $created ) ) {
			return 0;
		}

		return isset( $created['term_id'] ) ? (int) $created['term_id'] : 0;
	}

	/**
	 * Check whether a question already has a generated post.
	 *
	 * @param int $question_id Question row ID.
	 * @return bool
	 */
	public static function post_exists_for_question( $question_id ) {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required post lookup.
				'meta_value'       => (int) $question_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required post lookup.
				'suppress_filters' => false,
			)
		);

		return ! empty( $posts );
	}

	/**
	 * Return question IDs that already have a generated post.
	 *
	 * @return array<int, int>
	 */
	public static function generated_question_ids() {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
				self::META_KEY
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Publish a generated draft when it has body content.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public static function maybe_publish_on_save( $post_id, $post, $update ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		if ( 'draft' !== $post->post_status ) {
			return;
		}

		if ( '' === trim( (string) $post->post_content ) ) {
			return;
		}

		if ( ! get_post_meta( $post_id, self::META_KEY, true ) ) {
			return;
		}

		if ( self::$publishing ) {
			return;
		}

		self::$publishing = true;
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);
		self::$publishing = false;
	}

	/**
	 * Fill empty generated posts with dummy but category-relevant answers.
	 *
	 * Testing aid. Existing content is never overwritten and posts keep their
	 * current status.
	 *
	 * @return array{filled:int,skipped:int,errors:int}
	 */
	public static function fill_demo_answers() {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required post lookup.
				'suppress_filters' => false,
			)
		);

		$result = array(
			'filled'  => 0,
			'skipped' => 0,
			'errors'  => 0,
		);

		// Keep drafts as drafts; do not let maybe_publish_on_save publish them.
		self::$publishing = true;

		foreach ( is_array( $posts ) ? $posts : array() as $post_id ) {
			$post = get_post( (int) $post_id );

			if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
				$result['skipped']++;
				continue;
			}

			if ( '' !== trim( (string) $post->post_content ) ) {
				$result['skipped']++;
				continue;
			}

			$updated = wp_update_post(
				array(
					'ID'           => (int) $post->ID,
					'post_content' => self::demo_answer_html( $post ),
				),
				true
			);

			if ( is_wp_error( $updated ) || ! $updated ) {
				$result['errors']++;
				continue;
			}

			$result['filled']++;
		}

		self::$publishing = false;

		return $result;
	}

	/**
	 * Build a category-relevant sample answer for one generated post.
	 *
	 * @param WP_Post $post Generated post.
	 * @return string
	 */
	private static function demo_answer_html( $post ) {
		$question = wp_strip_all_tags( (string) $post->post_title );
		$category = 'Life';
		$terms    = wp_get_post_categories( (int) $post->ID, array( 'fields' => 'names' ) );

		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$category = (string) reset( $terms );
		}

		$prefix = bio_questions_prefix();

		if ( 0 === stripos( $category, $prefix ) ) {
			$category = substr( $category, strlen( $prefix ) );
		}

		$tag_terms = wp_get_post_tags( (int) $post->ID, array( 'fields' => 'names' ) );
		$tag       = is_array( $tag_terms ) && ! empty( $tag_terms ) ? (string) reset( $tag_terms ) : '';

		$samples = array(
			'childhood' => array( 'a long summer afternoon in the back garden, playing until the street lights came on', 'the garden and the quiet street outside', 'neighbours and cousins', 'safe and happily lost in play' ),
			'family'    => array( 'a crowded kitchen table where everyone talked over one another', 'the family kitchen table', 'parents, siblings and the wider family', 'noisy, warm and looked after' ),
			'home'      => array( 'a familiar room that still comes back in perfect detail', 'home and the streets nearby', 'the people who shared the house', 'calm and settled' ),
			'school'    => array( 'a classroom moment when a difficult idea finally made sense', 'the classroom and the playground', 'a patient teacher and a group of classmates', 'proud and a little surprised' ),
			'work'      => array( 'a busy day when the team pulled together to finish something important', 'the office, workshop or site', 'colleagues and a trusted supervisor', 'proud and part of something useful' ),
			'friends'   => array( 'an evening of easy conversation that lasted much longer than planned', 'a favourite cafe or someone’s front room', 'old friends who knew the whole story', 'relaxed and understood' ),
			'travel'    => array( 'a journey where the travelling mattered as much as the destination', 'a train window, a seaside town or a road over the hills', 'the travelling companions', 'curious and free' ),
			'holidays'  => array( 'a holiday routine that made the whole year feel special', 'a favourite seaside guest house or family caravan', 'the people who came along every year', 'excited and completely at ease' ),
			'hobbies'   => array( 'a rainy afternoon spent entirely absorbed in a favourite hobby', 'a corner of the front room or the workshop', 'a friend or mentor who shared the interest', 'curious and absorbed' ),
			'food'      => array( 'a Sunday kitchen filled with the smell of a slow-cooked family meal', 'the family kitchen table', 'the people who cooked and shared it', 'warm and looked after' ),
		);

		$key    = strtolower( $category );
		$sample = isset( $samples[ $key ] )
			? $samples[ $key ]
			: array( 'a quiet moment at home that still feels vivid', 'home and the streets nearby', 'family and old friends', 'calm and grateful' );

		$people = '' !== $tag ? $tag : $sample[2];
		$html   = array();
		$html[] = '<p><em>Sample answer for testing.</em></p>';
		$html[] = '<p>For <strong>' . esc_html( $question ) . '</strong>, a relevant memory is ' . esc_html( $sample[0] ) . '.</p>';
		$html[] = '<h3>Details worth remembering</h3>';
		$html[] = '<ul>';
		$html[] = '<li><strong>Place:</strong> ' . esc_html( $sample[1] ) . '</li>';
		$html[] = '<li><strong>People:</strong> ' . esc_html( $people ) . '</li>';
		$html[] = '<li><strong>Feeling:</strong> ' . esc_html( $sample[3] ) . '</li>';
		$html[] = '</ul>';
		$html[] = '<p>This is dummy content for testing. It is intentionally generic but relevant to the question and category.</p>';
		$html[] = '<p>See the <a href="' . esc_url( home_url( '/' ) ) . '">site home page</a> for context.</p>';

		return implode( "\n", $html );
	}

	/**
	 * Count generated posts.
	 *
	 * @return int
	 */
	public static function count_generated() {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required post lookup.
				'suppress_filters' => false,
			)
		);

		return is_array( $posts ) ? count( $posts ) : 0;
	}

	/**
	 * Delete every generated post.
	 *
	 * @return int Number of deleted posts.
	 */
	public static function clear_generated() {
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required post lookup.
				'suppress_filters' => false,
			)
		);

		$deleted = 0;

		foreach ( $posts as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$deleted++;
			}
		}

		return $deleted;
	}
}
