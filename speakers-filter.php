<?php
/**
 * Plugin Name: Speakers AJAX Filter (Custom UI + Pagination)
 * Description: Adds an AJAX-based filter with custom UI and pagination for the Speakers post type.
 * Version: 1.0.0
 * Author: CFT
 * Author URI: https://codeflies.com/
 * License: GPL2+
 * Text Domain: speakers-ajax-filter
 */

if (!defined('ABSPATH'))
    exit;

class Speakers_Filter_Plugin
{

    private $selected_topics = [];
    private $selected_locations = [];
    private $selected_genders = [];
    private $show_count = true;
    private $show_hierarchy = true;
    private $posts_per_page = 16;

    public function __construct()
    {
        add_shortcode('speakers_filter', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'scripts']);
        add_action('wp_ajax_get_speakers', [$this, 'get_speakers']);
        add_action('wp_ajax_nopriv_get_speakers', [$this, 'get_speakers']);

        // Clear cache when speaker posts are updated
        add_action('save_post_speaker', [$this, 'clear_filter_cache']);
        add_action('delete_post', [$this, 'clear_filter_cache']);
        add_action('set_object_terms', [$this, 'clear_filter_cache']);
    }

    public function clear_filter_cache()
    {
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_transient_timeout_%'");
    }

    public function scripts()
        {
            wp_enqueue_script('jquery');

            $version = rand(1000, 9999); // generates random number like 1234

            wp_enqueue_script(
                'speakers-filter',
                plugin_dir_url(__FILE__) . 'filter.js',
                ['jquery'],
                $version, // this becomes ?ver=1234
                true
            );

            wp_localize_script('speakers-filter', 'ajax_obj', [
                'ajaxurl' => admin_url('admin-ajax.php')
            ]);
        }
    public function render_shortcode($atts)
    {
        $atts = shortcode_atts([
            'topics' => '',
            'locations' => '',
            'genders' => '',
            'ranges' => '',
            'show_count' => 'true',
            'hierarchy' => 'true',
            'posts_per_page' => '16'
        ], $atts, 'speakers_filter');

        $this->selected_topics = !empty($atts['topics']) ? array_map('trim', explode(',', $atts['topics'])) : [];
        $this->selected_locations = !empty($atts['locations']) ? array_map('trim', explode(',', $atts['locations'])) : [];
        $this->selected_genders = !empty($atts['genders']) ? array_map('trim', explode(',', $atts['genders'])) : [];

        $this->show_count = filter_var($atts['show_count'], FILTER_VALIDATE_BOOLEAN);
        $this->show_hierarchy = filter_var($atts['hierarchy'], FILTER_VALIDATE_BOOLEAN);
        $this->posts_per_page = intval($atts['posts_per_page']);

        ob_start(); ?>
        <div class="container speakers-filter-container" data-posts-per-page="<?php echo $this->posts_per_page; ?>"
            data-selected-topics='<?php echo json_encode($this->selected_topics); ?>'
            data-selected-locations='<?php echo json_encode($this->selected_locations); ?>'
            data-selected-genders='<?php echo json_encode($this->selected_genders); ?>'
            data-show-count="<?php echo $this->show_count ? 'true' : 'false'; ?>"
            data-show-hierarchy="<?php echo $this->show_hierarchy ? 'true' : 'false'; ?>">

            <div class="content-wrapper-custom">
                <div class="content-wrapper-custom-inner">
                    <aside>
                        <div class="custom-filter">
                            <div class="text-end">
                                <div class="filter-toggle filter-close-icon">X</div>
                            </div>

                            <div class="custom-filter-block">
                                <div class="custom-filter-block-header">
                                    <h4>Topics</h4>
                                </div>
                                
                                <div class="custom-filter-block-content topics-filter"></div>
                            </div>

                            <div class="custom-filter-block">
                                <div class="custom-filter-block-header">
                                    <h4>Locations</h4>
                                </div>
                                <div class="custom-filter-block-content location-filter"></div>
                            </div>

                            <div class="custom-filter-block">
                                <div class="custom-filter-block-header">
                                    <h4>Gender</h4>
                                </div>
                                <div class="custom-filter-block-content gender-filter"></div>
                            </div>

                            <button class="clear-filter btn theme-btn w-full" disabled>Clear all filters</button>
                        </div>
                    </aside>

                    <div class="speakers-card-wrapper">
                        <div class="row">
                            <div class="col-md-12">
                                <div class="filter-icon filter-toggle">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 24 24">
                                        <path fill="none" stroke="currentcolor" stroke-linecap="round" stroke-miterlimit="10"
                                            stroke-width="1.5"
                                            d="M21.25 12H8.895m-4.361 0H2.75m18.5 6.607h-5.748m-4.361 0H2.75m18.5-13.214h-3.105m-4.361 0H2.75m13.214 2.18a2.18 2.18 0 1 0 0-4.36a2.18 2.18 0 0 0 0 4.36Zm-9.25 6.607a2.18 2.18 0 1 0 0-4.36a2.18 2.18 0 0 0 0 4.36Zm6.607 6.608a2.18 2.18 0 1 0 0-4.361a2.18 2.18 0 0 0 0 4.36Z" />
                                    </svg>
                                </div>
                                <div class="custom-search">
                                    <div class="form-group mt-0">
                                        <input type="text" class="search form-control"
                                            placeholder="Search or Refine Speakers by Name, Topic, Female, City, Country etc.">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row results"></div>
                        <div class="pagination-wrapper custom-pagination-wrapper"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php return ob_get_clean();
    }

    public function get_speakers()
    {
        $filters = $_POST['filters'];

        $posts_per_page = isset($_POST['posts_per_page']) ? intval($_POST['posts_per_page']) : 16;
        $show_count = isset($_POST['show_count']) ? filter_var($_POST['show_count'], FILTER_VALIDATE_BOOLEAN) : true;
        $show_hierarchy = isset($_POST['show_hierarchy']) ? filter_var($_POST['show_hierarchy'], FILTER_VALIDATE_BOOLEAN) : true;
        $selected_topics = isset($_POST['selected_topics']) ? json_decode(stripslashes($_POST['selected_topics']), true) : [];
        $selected_locations = isset($_POST['selected_locations']) ? json_decode(stripslashes($_POST['selected_locations']), true) : [];
        $selected_genders = isset($_POST['selected_genders']) ? json_decode(stripslashes($_POST['selected_genders']), true) : [];

        // Main query
        $tax_query = ['relation' => 'AND'];

        $map = [
            'topic' => 'speakers_topic_category',
            'location' => 'location_category',
            'gender' => 'gender_category',
        ];

        foreach ($map as $key => $tax) {
            if (!empty($filters[$key]) && is_array($filters[$key])) {
                $tax_query[] = [
                    'taxonomy' => $tax,
                    'field' => 'slug',
                    'terms' => $filters[$key],
                    'operator' => 'IN'
                ];
            }
        }

        $paged = !empty($filters['page']) ? intval($filters['page']) : 1;
        $search = !empty($filters['search']) ? sanitize_text_field($filters['search']) : '';

        $args = [
            'post_type' => 'speaker',
            'posts_per_page' => $posts_per_page,
            'paged' => $paged,
            's' => $search,
            'post_status' => 'publish'
        ];

        if (count($tax_query) > 1) {
            $args['tax_query'] = $tax_query;
        }

        $query = new WP_Query($args);

        // Generate speakers HTML
        ob_start();
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $img = get_the_post_thumbnail_url(get_the_ID(), 'medium');

                // Get speaker details for card back
                $speaker_location = get_the_terms(get_the_ID(), 'location_category');
                $location_names = !empty($speaker_location) ? wp_list_pluck($speaker_location, 'name') : [];
                $location_text = !empty($location_names) ? implode(', ', $location_names) : 'Location not specified';

                $speaker_topics = get_the_terms(get_the_ID(), 'speakers_topic_category');
                $topic_names = !empty($speaker_topics) ? wp_list_pluck($speaker_topics, 'name') : [];
                $topic_text = !empty($topic_names) ? implode(', ', $topic_names) : 'Topics not specified';

                $speaker_gender = get_the_terms(get_the_ID(), 'gender_category');
                $gender_names = !empty($speaker_gender) ? wp_list_pluck($speaker_gender, 'name') : [];
                $gender_text = !empty($gender_names) ? implode(', ', $gender_names) : 'Gender not specified';
                ?>
                <div class="col-xl-3 col-lg-4 col-md-6 col-12">
                    <div class="ais-hits--item">
                        <div class="speaker-card">
                            <div class="speaker-card-image"
                                style="background-image:url(<?php echo esc_url($img ?: 'https://via.placeholder.com/300'); ?>)"></div>
                            <div class="speaker-card-info">
                                <h3><?php the_title(); ?></h3>
                                <p><?php echo esc_html(wp_trim_words(get_the_excerpt() ?: 'No description available', 15)); ?></p>
                            </div>
                            <div class="speaker-card-cta">
                                <a href="<?php the_permalink(); ?>">See more</a>
                            </div>
                            <div class="card-back"
                                style="background-image: url(<?php echo esc_url($img ?: 'https://via.placeholder.com/300'); ?>)">
                                <div><a href="#!" title="<?php the_title(); ?>"><?php the_title(); ?></a></div>
                                <a rel="noopener nofollow"
                                    class="favorite speaker-favorite speaker-favorite-<?php echo get_the_ID(); ?>"
                                    href="javascript:void(0)" data-post-id="<?php echo get_the_ID(); ?>" data-favorite-type="unset">
                                    <i class="far fa-heart"></i>Add to favorites
                                </a>
                                <div class="location">Location: <?php echo esc_html($location_text); ?></div>
                                <div class="topics">Topics: <?php echo esc_html($topic_text); ?></div>
                                <div class="gender">Gender: <?php echo esc_html($gender_text); ?></div>
                                <div class="fee">Fee: P.O.A</div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            }
        } else {
            echo '<div class="col-12"><p>No speakers found</p></div>';
        }
        wp_reset_postdata();
        $html = ob_get_clean();

        // Pagination
        $pagination_html = '';
        if ($query->max_num_pages > 1) {
            $pages = paginate_links([
                'base' => str_replace(999999999, '%#%', get_pagenum_link(999999999)),
                'format' => '?paged=%#%',
                'current' => $paged,
                'total' => $query->max_num_pages,
                'type' => 'array',
                'prev_text' => 'Prev',
                'next_text' => 'Next'
            ]);

            if (!empty($pages)) {
                $pagination_html .= '<ul class="pagination">';
                foreach ($pages as $page) {
                    $page_num = 1;
                    if (preg_match('/page\/(\d+)/', $page, $matches)) {
                        $page_num = $matches[1];
                    } elseif (preg_match('/paged=(\d+)/', $page, $matches)) {
                        $page_num = $matches[1];
                    }

                    $active = strpos($page, 'current') !== false ? 'active' : '';
                    $page_text = strip_tags($page);

                    $pagination_html .= '<li class="' . $active . '">
                        <a href="javascript:void(0)" class="page-link" data-page="' . $page_num . '">' . $page_text . '</a>
                    </li>';
                }
                $pagination_html .= '</ul>';
            }
        }

        // Generate filter HTML
        $topics_html = $this->get_topics_html($selected_topics, $filters, $show_hierarchy, $show_count);
        $locations_html = $this->get_locations_html('location_category', 'location', $selected_locations, $filters, $show_count);
        $genders_html = $this->get_genders_html('gender_category', 'gender', $selected_genders, $filters, $show_count);

        wp_send_json([
            'html' => $html,
            'pagination' => $pagination_html,
            'filters' => [
                'topics' => $topics_html,
                'location' => $locations_html,
                'gender' => $genders_html
            ],
            'total' => $query->found_posts
        ]);
    }

    /**
     * Topics HTML - Only show terms with count > 0
     */
    private function get_topics_html($selected_topics, $active_filters, $show_hierarchy, $show_count)
    {
        $taxonomy = 'speakers_topic_category';

        if (empty($selected_topics)) {
            return '<p>No topics selected</p>';
        }

        $html = '<ul class="filter-list scroll-list">';

        foreach ($selected_topics as $topic_slug) {
            $term = get_term_by('slug', $topic_slug, $taxonomy);

            if ($term && !is_wp_error($term)) {
                $html .= $this->display_term_with_children_filtered($term, $taxonomy, $active_filters, 0, $show_count);
            }
        }

        $html .= '</ul>';

        // If no terms were added (all had zero count), show message
        if (trim($html) == '<ul class="filter-list"></ul>') {
            return '<p>No topics with speakers found</p>';
        }

        return $html;
    }

    /**
     * Display term with children - Only show if count > 0 or has children with posts
     */
    // private function display_term_with_children_filtered($term, $taxonomy, $active_filters, $depth, $show_count)
    // {
    //     // Get count for this term with current filters
    //     $count = $this->get_term_count($term->term_id, $taxonomy, $active_filters);

    //     // If count is 0, check if any children have posts
    //     if ($count == 0) {
    //         $children = get_terms([
    //             'taxonomy' => $taxonomy,
    //             'hide_empty' => false,
    //             'parent' => $term->term_id
    //         ]);

    //         $has_children_with_posts = false;
    //         if (!empty($children) && !is_wp_error($children)) {
    //             foreach ($children as $child) {
    //                 $child_count = $this->get_term_count($child->term_id, $taxonomy, $active_filters);
    //                 if ($child_count > 0) {
    //                     $has_children_with_posts = true;
    //                     break;
    //                 }
    //             }
    //         }

    //         // If no children with posts, skip this term
    //         if (!$has_children_with_posts) {
    //             return '';
    //         }
    //     }

    //     $active_terms = !empty($active_filters['topic']) ? $active_filters['topic'] : [];
    //     $checked = in_array($term->slug, $active_terms) ? 'checked' : '';

    //     // Indentation
    //     $style = $depth > 0 ? 'style="margin-left: ' . ($depth * 20) . 'px;"' : '';

    //     $html = '<li class="filter-item" ' . $style . '>';
    //     $html .= '<label>';
    //     $html .= '<input type="checkbox" class="filter" data-type="topic" value="' . esc_attr($term->slug) . '" ' . $checked . '> ';
    //     $html .= esc_html($term->name);
    //     if ($show_count && $count > 0) {
    //         $html .= ' <span class="count">(' . $count . ')</span>';
    //     }
    //     $html .= '</label>';

    //     // Check children
    //     $children = get_terms([
    //         'taxonomy' => $taxonomy,
    //         'hide_empty' => false,
    //         'parent' => $term->term_id
    //     ]);

    //     if (!empty($children) && !is_wp_error($children)) {
    //         foreach ($children as $child) {
    //             $child_html = $this->display_term_with_children_filtered($child, $taxonomy, $active_filters, $depth + 1, $show_count);
    //             if (!empty($child_html)) {
    //                 $html .= $child_html;
    //             }
    //         }
    //     }

    //     $html .= '</li>';

    //     return $html;
    // }

// Updated Code

    private function display_term_with_children_filtered($term, $taxonomy, $active_filters, $depth, $show_count)
            {
                // Get count for this term with current filters
                $count = $this->get_term_count($term->term_id, $taxonomy, $active_filters);

                // Skip terms without posts or children with posts
                if ($count == 0) {
                    $children = get_terms([
                        'taxonomy'   => $taxonomy,
                        'hide_empty' => false,
                        'parent'     => $term->term_id
                    ]);

                    $has_children_with_posts = false;
                    if (!empty($children) && !is_wp_error($children)) {
                        foreach ($children as $child) {
                            if ($this->get_term_count($child->term_id, $taxonomy, $active_filters) > 0) {
                                $has_children_with_posts = true;
                                break;
                            }
                        }
                    }

                    if (!$has_children_with_posts) {
                        return '';
                    }
                }

                $active_terms = !empty($active_filters['topic']) ? $active_filters['topic'] : [];
                $checked      = in_array($term->slug, $active_terms) ? 'checked' : '';

                // Unique collapse ID
                $collapse_id = 'collapse_' . $term->term_id;

                // Get children
                $children = get_terms([
                    'taxonomy'   => $taxonomy,
                    'hide_empty' => false,
                    'parent'     => $term->term_id
                ]);

                // =========================
                // PARENT & CHILD (CARD UI)
                // =========================
                if ($depth < 2) {

                    $html  = '<div class="card">';
                    $html .= '<div class="card-header" id="heading_' . $term->term_id . '">';
                    $html .= '<h5 class="mb-0">';

                    $html .= '<button type="button">';
                    $html .= '<label>';
                    $html .= '<input type="checkbox" class="filter" data-type="topic" value="' . esc_attr($term->slug) . '" ' . $checked . '> ';
                    $html .= esc_html($term->name);

                    if ($show_count && $count > 0) {
                        $html .= ' <span class="count">(' . $count . ')</span>';
                    }

                    $html .= '</label>';

                    // Toggle button only if children exist
                    if (!empty($children) && !is_wp_error($children)) {
                        $html .= '<div class="btn btn-link toggle-btn collapsed" 
                                    data-toggle="collapse" 
                                    data-target="#' . $collapse_id . '" 
                                    aria-expanded="false"
                                    aria-controls="' . $collapse_id . '"></div>';
                    }

                    $html .= '</button>';
                    $html .= '</h5>';
                    $html .= '</div>';

                    // CHILDREN WRAPPER
                    if (!empty($children) && !is_wp_error($children)) {

                        $html .= '<div id="' . $collapse_id . '" class="collapse" 
                                    aria-labelledby="heading_' . $term->term_id . '" 
                                    data-parent="#accordion">';

                        $html .= '<div class="card-body">';

                        foreach ($children as $child) {
                            $child_html = $this->display_term_with_children_filtered(
                                $child,
                                $taxonomy,
                                $active_filters,
                                $depth + 1,
                                $show_count
                            );

                            if (!empty($child_html)) {
                                $html .= $child_html;
                            }
                        }

                        $html .= '</div></div>';
                    }

                    $html .= '</div>';

                    return $html;
                }

                // =========================
                // GRANDCHILD (LIST UI)
                // =========================
                else {

                    $html  = '<ul><li>';
                    $html .= '<label>';
                    $html .= '<input type="checkbox" class="filter" data-type="topic" value="' . esc_attr($term->slug) . '" ' . $checked . '> ';
                    $html .= esc_html($term->name);

                    if ($show_count && $count > 0) {
                        $html .= ' <span class="count">(' . $count . ')</span>';
                    }

                    $html .= '</label>';
                    $html .= '</li></ul>';

                    return $html;
                }
            }


    /**
     * Locations HTML - Only show terms with count > 0
     */
    // private function get_locations_html($taxonomy, $type, $selected, $active_filters, $show_count)
    // {
    //     $terms = [];

    //     // If no specific locations are selected in shortcode, get all location terms
    //     if (empty($selected) || (is_array($selected) && (empty($selected[0]) || $selected[0] == ''))) {
    //         $all_terms = get_terms([
    //             'taxonomy' => $taxonomy,
    //             'hide_empty' => false,
    //             'orderby' => 'name',
    //             'order' => 'ASC'
    //         ]);

    //         if (!empty($all_terms) && !is_wp_error($all_terms)) {
    //             $terms = $all_terms;
    //         }
    //     } else {
    //         // Get specific locations from shortcode
    //         foreach ($selected as $slug) {
    //             $slug = trim($slug);
    //             $term = get_term_by('slug', $slug, $taxonomy);
    //             if ($term && !is_wp_error($term)) {
    //                 $terms[] = $term;
    //             }
    //         }
    //     }

    //     if (empty($terms)) {
    //         return '<p>No locations available</p>';
    //     }

    //     $active = !empty($active_filters[$type]) ? $active_filters[$type] : [];
    //     $html = '<div class="location-filter-list scroll-list">';
    //     $has_visible_terms = false;

    //     foreach ($terms as $term) {
    //         // Get count for this term with current filters
    //         $count = $this->get_term_count($term->term_id, $taxonomy, $active_filters);

    //         // Skip if count is 0
    //         if ($count == 0) {
    //             continue;
    //         }

    //         $has_visible_terms = true;
    //         $checked = in_array($term->slug, $active) ? 'checked' : '';

    //         $html .= '<div class="filter-item">';
    //         $html .= '<label>';
    //         $html .= '<input type="checkbox" class="filter-cb" data-type="' . $type . '" value="' . esc_attr($term->slug) . '" ' . $checked . '>';
    //         $html .= ' ' . esc_html($term->name);
    //         if ($show_count) {
    //             $html .= ' <span class="count">(' . $count . ')</span>';
    //         }
    //         $html .= '</label>';
    //         $html .= '</div>';
    //     }

    //     $html .= '</div>';

    //     if (!$has_visible_terms) {
    //         return '<p>No locations with speakers found</p>';
    //     }

    //     return $html;
    // }

    //Updated Code

    private function get_locations_html($taxonomy, $type, $selected, $active_filters, $show_count)
{
    // Get all terms
    $all_terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'orderby'    => 'name',
        'order'      => 'ASC'
    ]);

    if (empty($all_terms) || is_wp_error($all_terms)) {
        return '<p>No locations available</p>';
    }

    // Build hierarchical tree
    $tree = [];
    foreach ($all_terms as $term) {
        $tree[$term->parent][] = $term;
    }

    $active = !empty($active_filters[$type]) ? $active_filters[$type] : [];

    $html  = '<div class="custom-filter-block-content">';
    $html .= '<div id="accordion-' . esc_attr($taxonomy) . '">';

    if (!empty($tree[0])) {
        foreach ($tree[0] as $parent) {
            $html .= $this->render_term_card($parent, $tree, $taxonomy, $type, $active, $active_filters, $show_count, 0);
        }
    }

    $html .= '</div></div>';

    return $html;
}

private function render_term_card($term, $tree, $taxonomy, $type, $active, $active_filters, $show_count, $level)
{
    $count = $this->get_term_count($term->term_id, $taxonomy, $active_filters);

    if ($count == 0) {
        return '';
    }

    $checked = in_array($term->slug, $active) ? 'checked' : '';

    // Unique collapse IDs
    $collapse_id = 'collapse-' . $taxonomy . '-' . $term->term_id;
    $heading_id  = 'heading-' . $taxonomy . '-' . $term->term_id;

    $html  = '<div class="card level-' . $level . '">';
    $html .= '<div class="card-header" id="' . esc_attr($heading_id) . '">';
    $html .= '<h5 class="mb-0">';

    $html .= '<button class="d-flex justify-content-between w-100">';

    // Checkbox + label
    $html .= '<label>';
    $html .= '<input type="checkbox" class="filter" data-type="' . esc_attr($type) . '" value="' . esc_attr($term->slug) . '" ' . $checked . '>';
    $html .= ' ' . esc_html($term->name);

    if ($show_count) {
        $html .= ' <span class="count">(' . $count . ')</span>';
    }

    $html .= '</label>';

    // Toggle button only if children exist
    if (!empty($tree[$term->term_id])) {
        $html .= '<div class="btn btn-link toggle-btn collapsed" 
                    data-toggle="collapse" 
                    data-target="#' . esc_attr($collapse_id) . '" 
                    aria-expanded="false" 
                    aria-controls="' . esc_attr($collapse_id) . '">
                  </div>';
    }

    $html .= '</button>';
    $html .= '</h5>';
    $html .= '</div>';

    // Children
    if (!empty($tree[$term->term_id])) {
        $html .= '<div id="' . esc_attr($collapse_id) . '" class="collapse" aria-labelledby="' . esc_attr($heading_id) . '">';
        $html .= '<div class="card-body">';

        foreach ($tree[$term->term_id] as $child) {
            $html .= $this->render_term_card($child, $tree, $taxonomy, $type, $active, $active_filters, $show_count, $level + 1);
        }

        $html .= '</div></div>';
    }

    $html .= '</div>';

    return $html;
}


    /**
     * Gender HTML - Only show terms with count > 0
     */
    private function get_genders_html($taxonomy, $type, $selected, $active_filters, $show_count)
    {
        $terms = [];

        // If no specific genders are selected in shortcode, get all gender terms
        if (empty($selected) || (is_array($selected) && (empty($selected[0]) || $selected[0] == ''))) {
            $all_terms = get_terms([
                'taxonomy' => $taxonomy,
                'hide_empty' => false,
                'orderby' => 'name',
                'order' => 'ASC'
            ]);

            if (!empty($all_terms) && !is_wp_error($all_terms)) {
                $terms = $all_terms;
            }
        } else {
            // Get specific genders from shortcode
            foreach ($selected as $slug) {
                $slug = trim($slug);
                $term = get_term_by('slug', $slug, $taxonomy);
                if ($term && !is_wp_error($term)) {
                    $terms[] = $term;
                }
            }
        }

        if (empty($terms)) {
            return '<p>No gender options available</p>';
        }

        $active = !empty($active_filters[$type]) ? $active_filters[$type] : [];
        $html = '<div class="gender-filter-list">';
        $has_visible_terms = false;

        foreach ($terms as $term) {
            // Get count for this term with current filters
            $count = $this->get_term_count($term->term_id, $taxonomy, $active_filters);

            // Skip if count is 0
            if ($count == 0) {
                continue;
            }

            $has_visible_terms = true;
            $checked = in_array($term->slug, $active) ? 'checked' : '';

            $html .= '<div class="filter-item">';
            $html .= '<label>';
            $html .= '<input type="checkbox" class="filter-cb" data-type="' . $type . '" value="' . esc_attr($term->slug) . '" ' . $checked . '>';
            $html .= ' ' . esc_html($term->name);
            if ($show_count) {
                $html .= ' <span class="count">(' . $count . ')</span>';
            }
            $html .= '</label>';
            $html .= '</div>';
        }

        $html .= '</div>';

        if (!$has_visible_terms) {
            return '<p>No genders with speakers found</p>';
        }

        return $html;
    }

    /**
     * Get term count with all active filters - Optimized with caching
     */
    private function get_term_count($term_id, $taxonomy, $active_filters)
    {
        $args = [
            'post_type' => 'speaker',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'post_status' => 'publish'
        ];

        $tax_query = ['relation' => 'AND'];

        // Current term
        $tax_query[] = [
            'taxonomy' => $taxonomy,
            'field' => 'term_id',
            'terms' => $term_id,
            'operator' => 'IN'
        ];

        // Add other active filters
        $map = [
            'topic' => 'speakers_topic_category',
            'location' => 'location_category',
            'gender' => 'gender_category'
        ];

        foreach ($map as $key => $tax) {
            if ($tax == $taxonomy)
                continue;

            if (!empty($active_filters[$key]) && is_array($active_filters[$key])) {
                $tax_query[] = [
                    'taxonomy' => $tax,
                    'field' => 'slug',
                    'terms' => $active_filters[$key],
                    'operator' => 'IN'
                ];
            }
        }

        // Add search filter if exists
        if (!empty($active_filters['search'])) {
            $args['s'] = sanitize_text_field($active_filters['search']);
        }

        $args['tax_query'] = $tax_query;

        // Use transient for caching to improve performance
        $cache_key = 'term_count_' . $term_id . '_' . md5(serialize($active_filters));
        $count = get_transient($cache_key);

        if (false === $count) {
            $query = new WP_Query($args);
            $count = $query->found_posts;
            set_transient($cache_key, $count, 300); // Cache for 5 minutes
        }

        return $count;
    }

}

new Speakers_Filter_Plugin();