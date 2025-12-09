<?php
/*
Plugin Name: Softvence Product Reviews
Description: Custom product review system for Softvence task.
Version: 1.0
Author: Your Name
*/

if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * 1. Custom Post Type: sv_review
 */
function sv_register_review_cpt() {
    $labels = array(
        'name'          => 'Reviews',
        'singular_name' => 'Review',
    );

    $args = array(
        'label'     => 'Reviews',
        'labels'    => $labels,
        'public'    => false,
        'show_ui'   => true,
        'supports'  => array( 'title', 'editor' ),
        'menu_icon' => 'dashicons-star-half',
    );

    register_post_type( 'sv_review', $args );
}
add_action( 'init', 'sv_register_review_cpt' );

/*
 * 2. Meta box (rating, age, verified)
 */
function sv_review_meta_box() {
    add_meta_box(
        'sv_review_details',
        'Review Details',
        'sv_review_meta_box_html',
        'sv_review'
    );
}
add_action( 'add_meta_boxes', 'sv_review_meta_box' );

function sv_review_meta_box_html( $post ) {
    $rating    = get_post_meta( $post->ID, '_sv_rating', true );
    $age_range = get_post_meta( $post->ID, '_sv_age_range', true );
    $verified  = get_post_meta( $post->ID, '_sv_verified', true );
    ?>
    <p>
        <label>Rating (1–5):</label><br>
        <input type="number" name="sv_rating" min="1" max="5" value="<?php echo esc_attr( $rating ); ?>">
    </p>
    <p>
        <label>Age Range:</label><br>
        <input type="text" name="sv_age_range" value="<?php echo esc_attr( $age_range ); ?>">
    </p>
    <p>
        <label>
            <input type="checkbox" name="sv_verified" value="1" <?php checked( $verified, '1' ); ?>>
            Verified Buyer
        </label>
    </p>
    <?php
}

/*
 * 3. Save meta fields
 */
function sv_save_review_meta( $post_id ) {
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    if ( isset( $_POST['sv_rating'] ) ) {
        update_post_meta( $post_id, '_sv_rating', intval( $_POST['sv_rating'] ) );
    }

    if ( isset( $_POST['sv_age_range'] ) ) {
        update_post_meta( $post_id, '_sv_age_range', sanitize_text_field( $_POST['sv_age_range'] ) );
    }

    $verified = isset( $_POST['sv_verified'] ) ? '1' : '0';
    update_post_meta( $post_id, '_sv_verified', $verified );
}
add_action( 'save_post_sv_review', 'sv_save_review_meta' );

/*
 * 4. Frontend review form shortcode: [sv_review_form]
 */
function sv_review_form_shortcode() {

    // Handle form submit
    if ( isset( $_POST['sv_submit_review'] ) ) {

        $title     = sanitize_text_field( $_POST['sv_title'] ?? '' );
        $content   = sanitize_textarea_field( $_POST['sv_content'] ?? '' );
        $name      = sanitize_text_field( $_POST['sv_name'] ?? '' );
        $email     = sanitize_email( $_POST['sv_email'] ?? '' );
        $age_range = sanitize_text_field( $_POST['sv_age_range'] ?? '' );
        $rating    = intval( $_POST['sv_rating'] ?? 0 );

        if ( $title && $content && $name && $email && $rating ) {

            $post_id = wp_insert_post( array(
                'post_type'    => 'sv_review',
                'post_title'   => $title,
                'post_content' => $content,
                'post_status'  => 'pending',
            ) );

            if ( $post_id ) {
                update_post_meta( $post_id, '_sv_rating', $rating );
                update_post_meta( $post_id, '_sv_age_range', $age_range );
                update_post_meta( $post_id, '_sv_verified', '1' );
                update_post_meta( $post_id, '_sv_name', $name );
                update_post_meta( $post_id, '_sv_email', $email );

                echo '<p class="sv-success">Thanks! Your review is submitted for approval.</p>';
            }
        } else {
            echo '<p class="sv-error">Please fill in all required fields.</p>';
        }
    }

    ob_start();
    ?>

    <form class="sv-review-form" method="post" enctype="multipart/form-data">
        <h2>Write a Review</h2>

        <p>
            <label>Review Title*</label><br>
            <input type="text" name="sv_title" required>
        </p>

        <p>
            <label>Review Description*</label><br>
            <textarea name="sv_content" rows="4" required></textarea>
        </p>

        <p>
            <label>Star Rating*</label><br>
            <input type="number" name="sv_rating" min="1" max="5" required>
        </p>

        <p>
            <label>Upload (JPG/PNG/PDF)</label><br>
            <input type="file" name="sv_file" accept=".jpg,.jpeg,.png,.pdf">
        </p>

        <h3>Your Profile</h3>

        <p class="sv-profile-buttons">
            <button type="button">Continue with Facebook</button>
            <button type="button">Continue with Google</button>
        </p>

        <p>
            <label>Name*</label><br>
            <input type="text" name="sv_name" required>
        </p>

        <p>
            <label>Email*</label><br>
            <input type="email" name="sv_email" required>
        </p>

        <p>
            <label>Age Range (optional)</label><br>
            <input type="text" name="sv_age_range" placeholder="25 – 34">
        </p>

        <p>
            <label>
                <input type="checkbox" name="sv_agree" required>
                I agree to the terms and conditions
            </label>
        </p>

        <p>
            <button type="submit" name="sv_submit_review">Agree &amp; Submit</button>
        </p>
    </form>

    <?php
    return ob_get_clean();
}
add_shortcode( 'sv_review_form', 'sv_review_form_shortcode' );

/*
 * 5. Frontend review list + filters: [sv_review_list]
 */
function sv_review_list_shortcode( $atts ) {
    $atts = shortcode_atts(
        array(
            'limit' => 10,
        ),
        $atts
    );

    ob_start();

    // Read current filters from URL
    $search = isset( $_GET['sv_search'] ) ? sanitize_text_field( $_GET['sv_search'] ) : '';
    $rating = isset( $_GET['sv_rating'] ) ? intval( $_GET['sv_rating'] ) : 0;
    $age    = isset( $_GET['sv_age'] ) ? sanitize_text_field( $_GET['sv_age'] ) : '';

    ?>
    <form class="sv-filter-form" method="get">
        <div>
            <label>Search</label><br>
            <input type="text" name="sv_search" value="<?php echo esc_attr( $search ); ?>">
        </div>

        <div>
            <label>Rating</label><br>
            <select name="sv_rating">
                <option value="0">Any</option>
                <option value="5" <?php selected( $rating, 5 ); ?>>5 stars</option>
                <option value="4" <?php selected( $rating, 4 ); ?>>4+ stars</option>
                <option value="3" <?php selected( $rating, 3 ); ?>>3+ stars</option>
            </select>
        </div>

        <div>
            <label>Age Range</label><br>
            <select name="sv_age">
                <option value="">Any</option>
                <option value="18-24" <?php selected( $age, '18-24' ); ?>>18–24</option>
                <option value="25-34" <?php selected( $age, '25-34' ); ?>>25–34</option>
                <option value="35-44" <?php selected( $age, '35-44' ); ?>>35–44</option>
                <option value="45-54" <?php selected( $age, '45-54' ); ?>>45–54</option>
                <option value="55-64" <?php selected( $age, '55-64' ); ?>>55–64</option>
                <option value="65+"   <?php selected( $age, '65+' );   ?>>65+</option>
            </select>
        </div>

        <div>
            <button type="submit">Filter</button>
        </div>
    </form>
    <?php

    // Build meta_query based on filters
    $meta_query = array( 'relation' => 'AND' );

    if ( $rating > 0 ) {
        $meta_query[] = array(
            'key'     => '_sv_rating',
            'value'   => $rating,
            'compare' => '>=',
            'type'    => 'NUMERIC',
        );
    }

    if ( $age ) {
        $meta_query[] = array(
            'key'     => '_sv_age_range',
            'value'   => $age,
            'compare' => '=',
        );
    }

    $args = array(
        'post_type'      => 'sv_review',
        'post_status'    => 'publish',
        'posts_per_page' => intval( $atts['limit'] ),
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    if ( $search ) {
        $args['s'] = $search;
    }

    if ( count( $meta_query ) > 1 ) {
        $args['meta_query'] = $meta_query;
    }

    $query = new WP_Query( $args );

    if ( $query->have_posts() ) {
        echo '<div class="sv-review-list">';
        while ( $query->have_posts() ) {
            $query->the_post();

            $rating    = get_post_meta( get_the_ID(), '_sv_rating', true );
            $age_range = get_post_meta( get_the_ID(), '_sv_age_range', true );
            $verified  = get_post_meta( get_the_ID(), '_sv_verified', true );
            $name      = get_post_meta( get_the_ID(), '_sv_name', true );

            echo '<div class="sv-review-item">';
                echo '<div class="sv-review-header">';
                    echo '<strong>' . esc_html( $name ?: get_the_title() ) . '</strong> ';
                    if ( $verified === '1' ) {
                        echo '<span class="sv-badge">Verified Buyer</span>';
                    }
                    echo '<span class="sv-date">' . get_the_date() . '</span>';
                echo '</div>';

                echo '<div class="sv-rating">Rating: ' . str_repeat( '★', intval( $rating ) ) . '</div>';

                if ( $age_range ) {
                    echo '<div class="sv-age">Age Range: ' . esc_html( $age_range ) . '</div>';
                }

                echo '<div class="sv-content">' . wp_kses_post( get_the_content() ) . '</div>';
            echo '</div>';
        }
        echo '</div>';
        wp_reset_postdata();
    } else {
        echo '<p>No reviews found.</p>';
    }

    return ob_get_clean();
}
add_shortcode( 'sv_review_list', 'sv_review_list_shortcode' );

/*
 * 6. Admin moderation: Reviews → Moderation
 */
function sv_register_review_moderation_page() {
    add_submenu_page(
        'edit.php?post_type=sv_review',
        'Review Moderation',
        'Moderation',
        'manage_options',
        'sv-review-moderation',
        'sv_review_moderation_page_html'
    );
}
add_action( 'admin_menu', 'sv_register_review_moderation_page' );

function sv_review_moderation_page_html() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    echo '<div class="wrap"><h1>Pending Reviews</h1>';

    // Handle approve / reject
    if ( isset( $_GET['sv_action'], $_GET['review_id'] ) ) {
        $review_id = intval( $_GET['review_id'] );

        if ( $_GET['sv_action'] === 'approve' ) {
            wp_update_post( array(
                'ID'          => $review_id,
                'post_status' => 'publish',
            ) );
            echo '<div class="updated notice"><p>Review approved.</p></div>';
        } elseif ( $_GET['sv_action'] === 'reject' ) {
            wp_update_post( array(
                'ID'          => $review_id,
                'post_status' => 'trash',
            ) );
            echo '<div class="updated notice"><p>Review rejected.</p></div>';
        }
    }

    $pending = new WP_Query( array(
        'post_type'      => 'sv_review',
        'post_status'    => 'pending',
        'posts_per_page' => 20,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );

    if ( $pending->have_posts() ) {
        echo '<table class="widefat fixed striped">';
        echo '<thead><tr>
                <th>Title</th>
                <th>Rating</th>
                <th>Name</th>
                <th>Date</th>
                <th>Actions</th>
              </tr></thead><tbody>';

        while ( $pending->have_posts() ) {
            $pending->the_post();

            $rating = get_post_meta( get_the_ID(), '_sv_rating', true );
            $name   = get_post_meta( get_the_ID(), '_sv_name', true );

            $approve_url = add_query_arg( array(
                'post_type' => 'sv_review',
                'page'      => 'sv-review-moderation',
                'sv_action' => 'approve',
                'review_id' => get_the_ID(),
            ), admin_url( 'edit.php' ) );

            $reject_url = add_query_arg( array(
                'post_type' => 'sv_review',
                'page'      => 'sv-review-moderation',
                'sv_action' => 'reject',
                'review_id' => get_the_ID(),
            ), admin_url( 'edit.php' ) );

            echo '<tr>';
                echo '<td>' . esc_html( get_the_title() ) . '</td>';
                echo '<td>' . intval( $rating ) . '</td>';
                echo '<td>' . esc_html( $name ) . '</td>';
                echo '<td>' . esc_html( get_the_date() ) . '</td>';
                echo '<td>
                        <a href="' . esc_url( $approve_url ) . '">Approve</a> |
                        <a href="' . esc_url( $reject_url ) . '">Reject</a>
                      </td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        wp_reset_postdata();
    } else {
        echo '<p>No pending reviews.</p>';
    }

    echo '</div>';
}

/*
 * 7. Inline frontend styles – center layout & UI
 */
function sv_reviews_inline_styles() {
    ?>
    <style>
    /* overall page background & typography */
    body {
        background-color: #f5f2ec;
        color: #2b1f1a;
        font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }

    /* main content container (for block themes) */
    .wp-block-post-content,
    .entry-content {
        max-width: 960px;
        margin-left: auto;
        margin-right: auto;
    }

    /* Review form */
    .sv-review-form {
        width: 100%;
        max-width: 900px;
        margin: 40px auto;
        background-color: #fff9e9;
        padding: 24px 24px 32px;
        border-radius: 12px;
        border: 1px solid #e8dcc6;
    }
    .sv-review-form h2 {
        margin-bottom: 16px;
        font-size: 22px;
    }
    .sv-review-form h3 {
        margin-top: 20px;
        margin-bottom: 10px;
        font-size: 16px;
    }
    .sv-review-form p { margin-bottom: 12px; }

    .sv-review-form input[type="text"],
    .sv-review-form input[type="email"],
    .sv-review-form input[type="number"],
    .sv-review-form textarea {
        width: 100%;
        border-radius: 8px;
        border: 1px solid #e0cfae;
        padding: 10px 12px;
        background-color: #fffdf6;
        font-size: 14px;
    }

    .sv-profile-buttons {
        display: flex;
        gap: 12px;
    }
    .sv-review-form button[type="button"] {
        flex: 1;
        padding: 10px 12px;
        border-radius: 999px;
        border: 1px solid #e0cfae;
        background-color: #fffdf6;
        font-size: 14px;
    }

    .sv-review-form button[type="submit"] {
        margin-top: 8px;
        padding: 10px 24px;
        border-radius: 999px;
        border: none;
        background-color: #8c1f2a;
        color: #fff;
        font-size: 14px;
    }

    .sv-success {
        color: #1f7a3b;
        margin-bottom: 12px;
    }
    .sv-error {
        color: #b3261e;
        margin-bottom: 12px;
    }

    /* Filter box */
    .sv-filter-form {
        width: 100%;
        max-width: 900px;
        background-color: #fff9e9;
        border-radius: 12px;
        padding: 24px 24px 16px;
        margin: 32px auto 24px;
        border: 1px solid #e8dcc6;
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
    }
    .sv-filter-form label {
        font-size: 14px;
        font-weight: 500;
        margin-bottom: 4px;
        display: inline-block;
    }
    .sv-filter-form input[type="text"] {
        width: 100%;
        padding: 10px 36px 10px 14px;
        border-radius: 999px;
        border: 1px solid #e0cfae;
        background-color: #fffdf6;
        font-size: 14px;
    }
    .sv-filter-form select {
        width: 100%;
        padding: 8px 12px;
        border-radius: 999px;
        border: 1px solid #e0cfae;
        background-color: #fffdf6;
        font-size: 14px;
    }
    .sv-filter-form button[type="submit"] {
        padding: 8px 20px;
        border-radius: 999px;
        border: none;
        background-color: #8c1f2a;
        color: #fff;
        font-size: 14px;
        cursor: pointer;
    }

    /* Review list */
    .sv-review-list {
        border-top: 1px solid #e8dcc6;
        margin: 24px auto 40px;
        width: 100%;
        max-width: 900px;
    }
    .sv-review-item {
        display: grid;
        grid-template-columns: 1.2fr 3fr;
        gap: 16px;
        padding: 16px 0;
        border-bottom: 1px solid #f1e5d3;
    }
    .sv-review-header strong {
        display: block;
        font-weight: 600;
        margin-bottom: 2px;
    }
    .sv-badge {
        display: inline-block;
        font-size: 11px;
        padding: 2px 8px;
        border-radius: 999px;
        background-color: #fce5c3;
        color: #8c4a10;
        margin-right: 6px;
    }
    .sv-date {
        font-size: 11px;
        color: #7d7065;
    }
    .sv-rating {
        color: #e29b3f;
        margin-top: 4px;
        font-size: 13px;
    }
    .sv-age {
        font-size: 12px;
        color: #7d7065;
        margin-top: 2px;
    }
    .sv-content {
        font-size: 14px;
        line-height: 1.5;
    }
    </style>
    <?php
}
add_action( 'wp_head', 'sv_reviews_inline_styles' );
