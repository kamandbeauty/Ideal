<?php
defined('ABSPATH') || exit;

function filmaro_catalog_types() {
    return array(
        'filmaro_movie' => array('فیلم', 'فیلم‌ها'),
        'filmaro_series' => array('سریال', 'سریال‌ها'),
        'filmaro_season' => array('فصل', 'فصل‌ها'),
        'filmaro_episode' => array('قسمت', 'قسمت‌ها'),
    );
}

function filmaro_register_catalog() {
    foreach (filmaro_catalog_types() as $type => $labels) {
        register_post_type($type, array(
            'labels' => array('name' => $labels[1], 'singular_name' => $labels[0], 'add_new_item' => 'افزودن ' . $labels[0]),
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'rewrite' => false,
            'supports' => array('title', 'editor', 'excerpt', 'thumbnail'),
            'capability_type' => 'post',
            'map_meta_cap' => true,
            'menu_icon' => 'dashicons-video-alt3',
        ));
    }
    foreach (array('filmaro_genre'=>'ژانرها', 'filmaro_collection'=>'کالکشن‌ها', 'filmaro_cast'=>'بازیگران') as $taxonomy => $label) {
        register_taxonomy($taxonomy, array('filmaro_movie','filmaro_series'), array(
            'label' => $label, 'public' => false, 'show_ui' => true,
            'show_admin_column' => true, 'show_in_rest' => false,
            'hierarchical' => $taxonomy !== 'filmaro_cast', 'rewrite' => false,
        ));
    }
}

function filmaro_add_catalog_boxes() {
    foreach (array_keys(filmaro_catalog_types()) as $type) {
        add_meta_box('filmaro_details', 'مشخصات محتوا', 'filmaro_render_catalog_box', $type, 'normal');
    }
}

function filmaro_render_catalog_box($post) {
    wp_nonce_field('filmaro_save_details', 'filmaro_details_nonce');
    $fields = array(
        'year'=>array('سال انتشار', 'number'),
        'runtime'=>array('مدت (دقیقه)', 'number'),
        'age_rating'=>array('رده سنی', 'text'),
        'tmdb_id'=>array('شناسه TMDB', 'number'),
        'parent_id'=>array('شناسه والد (سریال برای فصل؛ فصل برای قسمت)', 'number'),
        'number'=>array('شماره فصل یا قسمت', 'number'),
        'jellyfin_id'=>array('شناسه داخلی Jellyfin (خصوصی)', 'text'),
    );
    if (in_array($post->post_type, array('filmaro_movie','filmaro_episode'), true)) {
        $fields['legacy_id'] = array('شناسه محتوا در API قدیمی (اختیاری)', 'number');
        $fields['intro_start'] = array('شروع تیتراژ (ثانیه)', 'number');
        $fields['intro_end'] = array('پایان تیتراژ (ثانیه)', 'number');
        $fields['recap_start'] = array('شروع خلاصه قسمت قبل (ثانیه)', 'number');
        $fields['recap_end'] = array('پایان خلاصه قسمت قبل (ثانیه)', 'number');
    }
    echo '<div dir="rtl">';
    foreach ($fields as $key => $field) {
        $value = get_post_meta($post->ID, '_filmaro_' . $key, true);
        printf('<p><label for="filmaro_%1$s">%2$s</label><br><input class="regular-text" id="filmaro_%1$s" name="filmaro[%1$s]" type="%3$s" value="%4$s" %5$s></p>',
            esc_attr($key), esc_html($field[0]), esc_attr($field[1]), esc_attr($value),
            $field[1] === 'number' ? 'min="0" step="1"' : 'maxlength="128"');
    }
    echo '<p>شناسه والد فقط برای فصل و قسمت لازم است. اطلاعات پخش و دسترسی خصوصی از API عمومی منتشر نمی‌شود.</p></div>';
}

function filmaro_save_catalog_meta($post_id, $post) {
    if (!isset(filmaro_catalog_types()[$post->post_type]) || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
    if (!current_user_can('edit_post', $post_id) || !isset($_POST['filmaro_details_nonce']) || !is_string($_POST['filmaro_details_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['filmaro_details_nonce'])), 'filmaro_save_details')) return;
    if (!isset($_POST['filmaro']) || !is_array($_POST['filmaro'])) return;
    $data = wp_unslash($_POST['filmaro']);
    foreach (array('year','runtime','tmdb_id','number') as $key) {
        if (isset($data[$key]) && is_scalar($data[$key])) {
            $value = max(0, (int) $data[$key]);
            if ($key === 'year' && $value > 2100) $value = 0;
            update_post_meta($post_id, '_filmaro_' . $key, $value);
        }
    }
    foreach (array('age_rating','jellyfin_id') as $key) {
        if (isset($data[$key]) && is_string($data[$key])) {
            update_post_meta($post_id, '_filmaro_' . $key, sanitize_text_field(substr($data[$key], 0, 128)));
        }
    }
    if (in_array($post->post_type, array('filmaro_movie','filmaro_episode'), true)) {
        foreach (array('legacy_id','intro_start','intro_end','recap_start','recap_end') as $key) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                update_post_meta($post_id, '_filmaro_' . $key, max(0, min(2147483647, (int)$data[$key])));
            }
        }
    }
    $expected = array('filmaro_season'=>'filmaro_series', 'filmaro_episode'=>'filmaro_season');
    if (isset($expected[$post->post_type], $data['parent_id']) && is_scalar($data['parent_id'])) {
        $parent_id = absint($data['parent_id']);
        $parent = $parent_id > 0 ? get_post($parent_id) : null;
        if ($parent && $parent->post_type === $expected[$post->post_type] && current_user_can('edit_post', $parent->ID)) {
            update_post_meta($post_id, '_filmaro_parent_id', $parent->ID);
        } else {
            delete_post_meta($post_id, '_filmaro_parent_id');
        }
    }
}

function filmaro_is_public_title($post) {
    if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !isset(filmaro_catalog_types()[$post->post_type])) return false;
    $expected = array('filmaro_season'=>'filmaro_series', 'filmaro_episode'=>'filmaro_season');
    if (!isset($expected[$post->post_type])) return true;
    $parent_id = (int) get_post_meta($post->ID, '_filmaro_parent_id', true);
    if ($parent_id <= 0) return false;
    $parent = get_post($parent_id);
    return $parent && $parent->post_type === $expected[$post->post_type] && filmaro_is_public_title($parent);
}

function filmaro_public_metadata($post) {
    $id = $post->ID;
    $out = array(
        'id' => $id,
        'type' => substr($post->post_type, 8),
        'title' => wp_strip_all_tags(get_the_title($post)),
        'description' => wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: $post->post_content)),
        'poster' => get_the_post_thumbnail_url($id, 'large') ?: null,
        'year' => (int) get_post_meta($id, '_filmaro_year', true),
        'runtime_minutes' => (int) get_post_meta($id, '_filmaro_runtime', true),
        'age_rating' => (string) get_post_meta($id, '_filmaro_age_rating', true),
        'number' => (int) get_post_meta($id, '_filmaro_number', true),
        'parent_id' => (int) get_post_meta($id, '_filmaro_parent_id', true),
        'updated_at' => get_post_modified_time('c', true, $post),
        'playback_markers' => filmaro_playback_markers($post),
        'genres' => array(), 'collections' => array(), 'cast' => array(),
    );
    foreach (array('genres'=>'filmaro_genre','collections'=>'filmaro_collection','cast'=>'filmaro_cast') as $key => $taxonomy) {
        $terms = get_the_terms($id, $taxonomy);
        if (is_array($terms)) {
            foreach ($terms as $term) $out[$key][] = array('id'=>(int)$term->term_id, 'name'=>$term->name, 'slug'=>$term->slug);
        }
    }
    return $out;
}
