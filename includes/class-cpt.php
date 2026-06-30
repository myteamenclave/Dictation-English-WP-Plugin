<?php
/**
 * Custom Post Type: dictation_lesson
 *
 * Registers the Lesson CPT, its taxonomies (difficulty, category),
 * and all post-meta fields used by the lesson model.
 *
 * Meta keys (all prefixed _dictation_):
 *   _dictation_audio_id       — WP attachment ID for the audio file
 *   _dictation_transcript     — full plain-text transcript
 *   _dictation_duration       — estimated duration in seconds
 *   _dictation_play_count     — total play count (public counter)
 *   _dictation_avg_accuracy   — cached average accuracy across all attempts
 *
 * @package DictationEnglish
 */

namespace DictationEnglish;

defined( 'ABSPATH' ) || exit;

/**
 * Class CPT
 */
class CPT {

	const POST_TYPE     = 'dictation_lesson';
	const TAXONOMY_DIFF = 'dictation_difficulty';
	const TAXONOMY_CAT  = 'dictation_category';

	// ── Registration ──────────────────────────────────────────────────────────

	/**
	 * Register CPT and taxonomies.  Hook: init.
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_post_type' ] );
		add_action( 'init', [ $this, 'register_taxonomies' ] );
		add_action( 'init', [ $this, 'register_meta' ] );
		add_filter( 'post_updated_messages', [ $this, 'updated_messages' ] );
	}

	/**
	 * Register the dictation_lesson custom post type.
	 */
	public function register_post_type(): void {
		$labels = [
			'name'                  => _x( 'Dictation Lessons', 'Post type general name', 'dictation-english' ),
			'singular_name'         => _x( 'Lesson', 'Post type singular name', 'dictation-english' ),
			'menu_name'             => _x( 'Dictation', 'Admin menu name', 'dictation-english' ),
			'name_admin_bar'        => _x( 'Lesson', 'Add new on admin bar', 'dictation-english' ),
			'add_new'               => __( 'Add New', 'dictation-english' ),
			'add_new_item'          => __( 'Add New Lesson', 'dictation-english' ),
			'new_item'              => __( 'New Lesson', 'dictation-english' ),
			'edit_item'             => __( 'Edit Lesson', 'dictation-english' ),
			'view_item'             => __( 'View Lesson', 'dictation-english' ),
			'all_items'             => __( 'All Lessons', 'dictation-english' ),
			'search_items'          => __( 'Search Lessons', 'dictation-english' ),
			'parent_item_colon'     => __( 'Parent Lessons:', 'dictation-english' ),
			'not_found'             => __( 'No lessons found.', 'dictation-english' ),
			'not_found_in_trash'    => __( 'No lessons found in Trash.', 'dictation-english' ),
			'featured_image'        => __( 'Lesson Cover Image', 'dictation-english' ),
			'set_featured_image'    => __( 'Set cover image', 'dictation-english' ),
			'remove_featured_image' => __( 'Remove cover image', 'dictation-english' ),
			'use_featured_image'    => __( 'Use as cover image', 'dictation-english' ),
			'archives'              => __( 'Lesson archives', 'dictation-english' ),
			'insert_into_item'      => __( 'Insert into lesson', 'dictation-english' ),
			'uploaded_to_this_item' => __( 'Uploaded to this lesson', 'dictation-english' ),
			'items_list'            => __( 'Lessons list', 'dictation-english' ),
			'items_list_navigation' => __( 'Lessons list navigation', 'dictation-english' ),
			'filter_items_list'     => __( 'Filter lessons list', 'dictation-english' ),
		];

		$args = [
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => false, // We add our own top-level menu.
			'query_var'          => true,
			'rewrite'            => [ 'slug' => 'dictation-lesson', 'with_front' => false ],
			'capability_type'    => 'post',
			'has_archive'        => 'dictation-lessons',
			'hierarchical'       => false,
			'menu_position'      => null,
			'supports'           => [ 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ],
			'show_in_rest'       => true,
			'rest_base'          => 'dictation-lessons',
			'menu_icon'          => 'dashicons-microphone',
		];

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Register difficulty and category taxonomies.
	 */
	public function register_taxonomies(): void {
		// ── Difficulty (non-hierarchical, like tags) ──────────────────────────
		register_taxonomy(
			self::TAXONOMY_DIFF,
			self::POST_TYPE,
			[
				'hierarchical'      => false,
				'labels'            => [
					'name'          => _x( 'Difficulty Levels', 'Taxonomy general name', 'dictation-english' ),
					'singular_name' => _x( 'Difficulty', 'Taxonomy singular name', 'dictation-english' ),
					'search_items'  => __( 'Search Difficulties', 'dictation-english' ),
					'all_items'     => __( 'All Difficulties', 'dictation-english' ),
					'edit_item'     => __( 'Edit Difficulty', 'dictation-english' ),
					'update_item'   => __( 'Update Difficulty', 'dictation-english' ),
					'add_new_item'  => __( 'Add New Difficulty', 'dictation-english' ),
					'new_item_name' => __( 'New Difficulty Name', 'dictation-english' ),
					'menu_name'     => __( 'Difficulty', 'dictation-english' ),
				],
				'show_ui'           => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => [ 'slug' => 'dictation-difficulty' ],
				'show_in_rest'      => true,
			]
		);

		// ── Category (hierarchical, like categories) ──────────────────────────
		register_taxonomy(
			self::TAXONOMY_CAT,
			self::POST_TYPE,
			[
				'hierarchical'      => true,
				'labels'            => [
					'name'              => _x( 'Lesson Categories', 'Taxonomy general name', 'dictation-english' ),
					'singular_name'     => _x( 'Category', 'Taxonomy singular name', 'dictation-english' ),
					'search_items'      => __( 'Search Categories', 'dictation-english' ),
					'all_items'         => __( 'All Categories', 'dictation-english' ),
					'parent_item'       => __( 'Parent Category', 'dictation-english' ),
					'parent_item_colon' => __( 'Parent Category:', 'dictation-english' ),
					'edit_item'         => __( 'Edit Category', 'dictation-english' ),
					'update_item'       => __( 'Update Category', 'dictation-english' ),
					'add_new_item'      => __( 'Add New Category', 'dictation-english' ),
					'new_item_name'     => __( 'New Category Name', 'dictation-english' ),
					'menu_name'         => __( 'Categories', 'dictation-english' ),
				],
				'show_ui'           => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => [ 'slug' => 'dictation-category' ],
				'show_in_rest'      => true,
			]
		);
	}

	/**
	 * Register post meta for REST API + block editor awareness.
	 */
	public function register_meta(): void {
		$common = [
			'single'        => true,
			'object_subtype' => self::POST_TYPE,
		];

		register_post_meta(
			self::POST_TYPE,
			'_dictation_audio_id',
			$common + [
				'type'              => 'integer',
				'description'       => __( 'WP Attachment ID of the audio file.', 'dictation-english' ),
				'sanitize_callback' => 'absint',
				'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				'show_in_rest'      => true,
			]
		);

		register_post_meta(
			self::POST_TYPE,
			'_dictation_transcript',
			$common + [
				'type'              => 'string',
				'description'       => __( 'Full plain-text transcript for the lesson.', 'dictation-english' ),
				'sanitize_callback' => 'wp_kses_post',
				'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				'show_in_rest'      => true,
			]
		);

		register_post_meta(
			self::POST_TYPE,
			'_dictation_duration',
			$common + [
				'type'              => 'integer',
				'description'       => __( 'Estimated lesson duration in seconds.', 'dictation-english' ),
				'sanitize_callback' => 'absint',
				'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				'show_in_rest'      => true,
			]
		);

		register_post_meta(
			self::POST_TYPE,
			'_dictation_play_count',
			$common + [
				'type'         => 'integer',
				'description'  => __( 'Total number of times the lesson audio was played.', 'dictation-english' ),
				'show_in_rest' => true,
			]
		);

		register_post_meta(
			self::POST_TYPE,
			'_dictation_avg_accuracy',
			$common + [
				'type'         => 'number',
				'description'  => __( 'Cached average accuracy across all user attempts.', 'dictation-english' ),
				'show_in_rest' => true,
			]
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Customise the post-updated admin notice messages.
	 *
	 * @param array<string,array<int,string>> $messages
	 * @return array<string,array<int,string>>
	 */
	public function updated_messages( array $messages ): array {
		global $post;

		$permalink = get_permalink( $post->ID );
		$link      = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $permalink ),
			__( 'View lesson', 'dictation-english' )
		);

		$messages[ self::POST_TYPE ] = [
			0  => '', // Unused.
			1  => sprintf( __( 'Lesson updated. %s', 'dictation-english' ), $link ),
			2  => __( 'Custom field updated.', 'dictation-english' ),
			3  => __( 'Custom field deleted.', 'dictation-english' ),
			4  => __( 'Lesson updated.', 'dictation-english' ),
			5  => isset( $_GET['revision'] ) // phpcs:ignore WordPress.Security.NonceVerification
				? sprintf( __( 'Lesson restored to revision from %s.', 'dictation-english' ), wp_post_revision_title( (int) $_GET['revision'], false ) ) // phpcs:ignore WordPress.Security.NonceVerification
				: false,
			6  => sprintf( __( 'Lesson published. %s', 'dictation-english' ), $link ),
			7  => __( 'Lesson saved.', 'dictation-english' ),
			8  => sprintf( __( 'Lesson submitted. <a target="_blank" href="%s">Preview lesson</a>', 'dictation-english' ), esc_url( add_query_arg( 'preview', 'true', $permalink ) ) ),
			9  => sprintf( __( 'Lesson scheduled for: <strong>%1$s</strong>. <a target="_blank" href="%2$s">Preview lesson</a>', 'dictation-english' ), date_i18n( __( 'M j, Y @ G:i', 'dictation-english' ), strtotime( $post->post_date ) ), esc_url( $permalink ) ),
			10 => sprintf( __( 'Lesson draft updated. <a target="_blank" href="%s">Preview lesson</a>', 'dictation-english' ), esc_url( add_query_arg( 'preview', 'true', $permalink ) ) ),
		];

		return $messages;
	}

	// ── Static model helpers ──────────────────────────────────────────────────

	/**
	 * Fetch a single lesson with all its meta as a plain object.
	 *
	 * @param int $lesson_id
	 * @return object|null
	 */
	public static function get_lesson( int $lesson_id ): ?object {
		$post = get_post( $lesson_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$audio_id   = (int) get_post_meta( $lesson_id, '_dictation_audio_id', true );
		$audio_url  = $audio_id ? wp_get_attachment_url( $audio_id ) : '';

		return (object) [
			'id'           => $post->ID,
			'title'        => $post->post_title,
			'description'  => $post->post_content,
			'excerpt'      => $post->post_excerpt,
			'slug'         => $post->post_name,
			'status'       => $post->post_status,
			'audio_id'     => $audio_id,
			'audio_url'    => $audio_url,
			'transcript'   => (string) get_post_meta( $lesson_id, '_dictation_transcript', true ),
			'duration'     => (int) get_post_meta( $lesson_id, '_dictation_duration', true ),
			'play_count'   => (int) get_post_meta( $lesson_id, '_dictation_play_count', true ),
			'avg_accuracy' => (float) get_post_meta( $lesson_id, '_dictation_avg_accuracy', true ),
			'thumbnail'    => get_the_post_thumbnail_url( $lesson_id, 'medium' ) ?: '',
			'permalink'    => get_permalink( $lesson_id ),
			'categories'   => wp_get_post_terms( $lesson_id, self::TAXONOMY_CAT, [ 'fields' => 'all' ] ),
			'difficulties' => wp_get_post_terms( $lesson_id, self::TAXONOMY_DIFF, [ 'fields' => 'all' ] ),
		];
	}

	/**
	 * Query lessons with optional filters.
	 *
	 * @param array<string,mixed> $args  Merged into WP_Query args.
	 * @return \WP_Post[]
	 */
	public static function query_lessons( array $args = [] ): array {
		$defaults = [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		$query = new \WP_Query( wp_parse_args( $args, $defaults ) );

		return $query->posts ?: [];
	}

	/**
	 * Duplicate a lesson (post + meta + terms).
	 *
	 * @param int $source_id
	 * @return int|false New post ID or false on failure.
	 */
	public static function duplicate_lesson( int $source_id ): int|false {
		$source = get_post( $source_id );

		if ( ! $source || self::POST_TYPE !== $source->post_type ) {
			return false;
		}

		// Create new post.
		$new_id = wp_insert_post( [
			'post_title'   => $source->post_title . ' ' . __( '(Copy)', 'dictation-english' ),
			'post_content' => $source->post_content,
			'post_excerpt' => $source->post_excerpt,
			'post_status'  => 'draft',
			'post_type'    => self::POST_TYPE,
			'post_author'  => get_current_user_id(),
		] );

		if ( is_wp_error( $new_id ) ) {
			return false;
		}

		// Copy meta.
		$meta_keys = [
			'_dictation_audio_id',
			'_dictation_transcript',
			'_dictation_duration',
		];

		foreach ( $meta_keys as $key ) {
			$value = get_post_meta( $source_id, $key, true );
			if ( '' !== $value ) {
				update_post_meta( $new_id, $key, $value );
			}
		}

		// Copy taxonomies.
		foreach ( [ self::TAXONOMY_CAT, self::TAXONOMY_DIFF ] as $tax ) {
			$terms = wp_get_post_terms( $source_id, $tax, [ 'fields' => 'ids' ] );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				wp_set_post_terms( $new_id, $terms, $tax );
			}
		}

		// Copy thumbnail.
		$thumb = get_post_thumbnail_id( $source_id );
		if ( $thumb ) {
			set_post_thumbnail( $new_id, $thumb );
		}

		return $new_id;
	}
}
