<?php
namespace Nebulas\EditorialMCP;
defined( 'ABSPATH' ) || exit;

function types_for( $uid ) {
    $out = array();
    foreach ( get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $type ) {
        if ( 'attachment' === $type->name || ! post_type_supports( $type->name, 'editor' )
            || ! user_can( $uid, $type->cap->create_posts ) ) {
            continue;
        }
        if ( ! in_array( $type->name, array( 'post', 'page' ), true )
            && ! in_array( $type->name, (array) get_option( 'nem_types', array() ), true ) ) {
            continue;
        }
        $out[ $type->name ] = $type;
    }
    return $out;
}

function allowed_taxonomies( $uid, $type ) {
    return array_filter( get_object_taxonomies( $type, 'objects' ), static function ( $tax ) use ( $uid ) {
        return $tax->public && $tax->show_in_rest && user_can( $uid, $tax->cap->assign_terms );
    } );
}

function media_item( $uid, $id ) {
    $file = get_post( $id );
    if ( ! $id || ! $file || 'attachment' !== $file->post_type || ! wp_attachment_is_image( $id )
        || 'inherit' !== $file->post_status || (int) $file->post_author !== $uid
        || ! user_can( $uid, 'upload_files' ) || ! user_can( $uid, 'edit_post', $id ) ) {
        return false;
    }
    return array( 'id' => $id, 'title' => $file->post_title, 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ),
        'file' => wp_basename( (string) get_attached_file( $id ) ), 'modified' => $file->post_modified_gmt );
}

function discover( $uid, $args ) {
    $result = array();
    foreach ( types_for( $uid ) as $name => $type ) {
        $result[ $name ] = array_keys( allowed_taxonomies( $uid, $name ) );
    }
    $tax = $args['taxonomy'] ?? '';
    $page = $args['page'] ?? 1;
    if ( ! is_int( $page ) || $page < 1 || $page > 10000 ) {
        return false;
    }
    $data = array( 'types' => $result, 'terms' => array(), 'images' => array(), 'page' => $page );
    if ( $tax ) {
        if ( ! in_array( $tax, array_merge( array(), ...array_values( $result ) ), true ) ) {
            return false;
        }
        $terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 30, 'offset' => ( $page - 1 ) * 30 ) );
        if ( is_wp_error( $terms ) ) {
            return false;
        }
        foreach ( $terms as $term ) {
            $data['terms'][] = array( 'id' => $term->term_id, 'name' => $term->name );
        }
    }
    if ( true === ( $args['images'] ?? false ) && user_can( $uid, 'upload_files' ) ) {
        foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image',
            'author' => $uid, 'posts_per_page' => 30, 'paged' => $page, 'fields' => 'ids' ) ) as $id ) {
            $image = media_item( $uid, $id );
            if ( $image ) {
                $data['images'][] = $image;
            }
        }
    }
    return $data;
}

function editorial_plan( $uid, $input ) {
    $name = $input['post_type'] ?? 'post';
    $type = is_string( $name ) ? ( types_for( $uid )[ $name ] ?? null ) : null;
    $target = $input['post_id'] ?? 0;
    $image = $input['image_id'] ?? 0;
    $terms = $input['terms'] ?? array();
    if ( ! $type || ! is_int( $target ) || $target < 0 || ! is_int( $image ) || $image < 0 || ! is_array( $terms ) ) {
        return false;
    }
    $plan = array( 'type' => $name, 'target' => $target, 'terms' => array(), 'meta' => array(), 'image' => null );
    if ( $target ) {
        $post = get_post( $target );
        if ( ! $post || $post->post_type !== $name || (int) $post->post_author !== $uid || ! empty( $input['publish_at'] )
            || ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) || ! user_can( $uid, 'edit_post', $target )
            || ( 'publish' === $post->post_status && ! user_can( $uid, $type->cap->publish_posts ) ) ) {
            return false;
        }
        $plan['status'] = $post->post_status;
        $plan['snapshot'] = hash( 'sha256', serialize( array( $post->to_array(), get_post_thumbnail_id( $target ),
            wp_get_object_terms( $target, get_object_taxonomies( $name ), array( 'fields' => 'tt_ids' ) ),
            get_post_meta( $target, '_nem_title', true ), get_post_meta( $target, '_nem_description', true ) ) ) );
    }
    if ( isset( $input['category_id'] ) ) {
        if ( isset( $terms['category'] ) ) {
            return false;
        }
        $terms['category'] = array( $input['category_id'] );
    }
    if ( 'post' === $name && ! $target && empty( $terms['category'] ) ) {
        return false;
    }
    $allowed = allowed_taxonomies( $uid, $name );
    foreach ( $terms as $tax => $ids ) {
        if ( ! isset( $allowed[ $tax ] ) || ! is_array( $ids ) || ! $ids || count( $ids ) > 20 ) {
            return false;
        }
        foreach ( $ids as $id ) {
            $term = is_int( $id ) && $id > 0 ? get_term( $id, $tax ) : false;
            if ( ! $term || is_wp_error( $term ) ) {
                return false;
            }
            $plan['terms'][ $tax ][ $id ] = $term->name;
        }
        ksort( $plan['terms'][ $tax ] );
    }
    if ( $image ) {
        $plan['image'] = media_item( $uid, $image );
        if ( ! $plan['image'] || ! post_type_supports( $name, 'thumbnail' ) ) {
            return false;
        }
    }
    foreach ( array( 'seo_title' => 100, 'description' => 320 ) as $field => $limit ) {
        if ( isset( $input[ $field ] ) ) {
            $value = $input[ $field ];
            if ( ! is_string( $value ) || strlen( $value ) > $limit || ! trim( $value ) || sanitize_text_field( $value ) !== $value ) {
                return false;
            }
            $plan['meta'][ 'seo_title' === $field ? '_nem_title' : '_nem_description' ] = $value;
        }
    }
    return $plan;
}

function apply_editorial( $pid, $plan ) {
    foreach ( $plan['terms'] as $tax => $labels ) {
        $ids = array_keys( $labels );
        if ( is_wp_error( wp_set_object_terms( $pid, $ids, $tax ) )
            || $ids !== wp_get_object_terms( $pid, $tax, array( 'fields' => 'ids', 'orderby' => 'term_id' ) ) ) {
            return false;
        }
    }
    if ( $plan['image'] ) {
        set_post_thumbnail( $pid, $plan['image']['id'] );
        if ( get_post_thumbnail_id( $pid ) !== $plan['image']['id'] ) {
            return false;
        }
    }
    foreach ( $plan['meta'] as $key => $value ) {
        update_post_meta( $pid, $key, wp_slash( $value ) );
        if ( get_post_meta( $pid, $key, true ) !== $value ) {
            return false;
        }
    }
    return true;
}

function seo_value( $field ) {
    if ( ! enabled() || ! is_singular() || post_password_required() || ! is_post_publicly_viewable( get_queried_object_id() )
        || defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
        return '';
    }
    return get_post_meta( get_queried_object_id(), '_nem_' . $field, true );
}
add_filter( 'pre_get_document_title', static function ( $title ) {
    return $title ?: esc_html( seo_value( 'title' ) );
} );
add_action( 'wp_head', static function () {
    $description = seo_value( 'description' );
    if ( $description ) {
        echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
    }
} );
