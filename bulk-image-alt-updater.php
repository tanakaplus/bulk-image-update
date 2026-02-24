<?php

/**
 * Plugin Name: Bulk Image Alt Updater
 * Plugin URI: https://github.com/your-username/bulk-image-alt-updater
 * Description: Updates missing alt text in Media Library images and optionally in posts/pages using those images.
 * Version: 1.2.0
 * Author: PlusNarrative
 * Author URI: https://plusnarrative.com
 * License: GPL2+
 */

defined('ABSPATH') or exit;

// Add menu under Tools
add_action('admin_menu', function () {
    add_management_page(
        'Bulk Alt Updater',
        'Bulk Alt Updater',
        'manage_options',
        'bulk-image-alt-updater',
        'bulk_alt_updater_page'
    );
});

function bulk_alt_updater_page()
{
?>
    <div class="wrap">
        <h1>Bulk Image Alt Updater</h1>
        <p>This tool updates image alt text based on file names.</p>

        <form method="post">
            <?php submit_button('Update Media Library Alt Texts', 'primary', 'update_media_alt'); ?>
        </form>

        <form method="post" style="margin-top:20px;">
            <?php submit_button('Update Alt Text in Post Content', 'secondary', 'update_post_alt'); ?>
        </form>

        <?php
        if (isset($_POST['update_media_alt'])) {
            $updated = securewp_run_media_alt_updater();
            echo '<div class="notice notice-success"><p>Media Library: Updated ' . esc_html($updated) . ' image(s).</p></div>';
        }

        if (isset($_POST['update_post_alt'])) {
            $posts_updated = securewp_run_post_content_alt_updater();
            echo '<div class="notice notice-success"><p>Posts Updated: ' . esc_html($posts_updated) . '</p></div>';
        }
        ?>
    </div>
<?php
}

// --- Step 1: Update Media Library Alt Texts ---
function securewp_run_media_alt_updater()
{
    $args = [
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'posts_per_page' => -1,
    ];

    $query = new WP_Query($args);
    $updated_count = 0;

    foreach ($query->posts as $attachment) {
        $alt = get_post_meta($attachment->ID, '_wp_attachment_image_alt', true);
        if (empty($alt)) {
            $filename = pathinfo(get_attached_file($attachment->ID), PATHINFO_FILENAME);
            $generated_alt = ucwords(str_replace(['-', '_'], ' ', $filename));
            update_post_meta($attachment->ID, '_wp_attachment_image_alt', $generated_alt);
            $updated_count++;
        }
    }

    return $updated_count;
}

// --- Step 2: Update Image Tags Inside Post Content ---
function securewp_run_post_content_alt_updater()
{
    global $wpdb;
    $posts = $wpdb->get_results("SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type IN ('post', 'page') AND post_status = 'publish'");

    $updated_posts = 0;

    foreach ($posts as $post) {
        $content = $post->post_content;
        $original_content = $content;

        // Match all <img> tags
        preg_match_all('/<img[^>]+>/i', $content, $images);

        if (!empty($images[0])) {
            foreach ($images[0] as $img_html) {
                // Check if alt is missing or empty
                if (!preg_match('/alt=["\'].*?["\']/', $img_html) || preg_match('/alt=["\']{0,1}["\']{0,1}/', $img_html)) {
                    // Extract src
                    if (preg_match('/src=["\']([^"\']+)["\']/', $img_html, $src_match)) {
                        $src = $src_match[1];
                        $attachment_id = attachment_url_to_postid($src);

                        if ($attachment_id) {
                            $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                            if (!empty($alt)) {
                                // Replace or insert alt attribute
                                $new_img = preg_replace('/<img(.*?)>/i', '<img$1 alt="' . esc_attr($alt) . '">', $img_html);
                                $content = str_replace($img_html, $new_img, $content);
                            }
                        }
                    }
                }
            }
        }

        if ($content !== $original_content) {
            wp_update_post([
                'ID' => $post->ID,
                'post_content' => $content
            ]);
            $updated_posts++;
        }
    }

    return $updated_posts;
}
