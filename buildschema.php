<?php
/**
 * Plugin Name:       BuildSchema
 * Plugin URI:        https://example.com/buildschema
 * Description:       Tự động sinh Schema.org (JSON-LD) dạng Product/AggregateOffer cho các trang danh mục sản phẩm (product_cat) của WooCommerce. Tương tự chức năng của "Schema & Structured Data for WP & AMP" nhưng tập trung riêng cho trang danh mục sản phẩm.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            BuildSchema
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       buildschema
 * Domain Path:       /languages
 * WC requires at least: 4.0
 */

if (!defined('ABSPATH')) {
    exit; // Không cho truy cập trực tiếp.
}

define('BUILDSCHEMA_VERSION', '1.0.0');
define('BUILDSCHEMA_PLUGIN_FILE', __FILE__);
define('BUILDSCHEMA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BUILDSCHEMA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BUILDSCHEMA_OPTION_KEY', 'buildschema_settings');

/**
 * Class chính của plugin.
 */
final class BuildSchema_Plugin
{
    /** @var BuildSchema_Plugin|null */
    private static $instance = null;

    /**
     * Lấy singleton instance.
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('admin_notices', [$this, 'maybe_show_woocommerce_notice']);

        add_action('admin_menu', [$this, 'register_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);

        add_action('wp_head', [$this, 'output_product_category_schema']);
    }

    /**
     * Load text domain cho đa ngôn ngữ.
     */
    public function load_textdomain()
    {
        load_plugin_textdomain('buildschema', false, dirname(plugin_basename(BUILDSCHEMA_PLUGIN_FILE)) . '/languages');
    }

    /**
     * Thông báo nếu WooCommerce chưa được kích hoạt.
     */
    public function maybe_show_woocommerce_notice()
    {
        if (class_exists('WooCommerce')) {
            return;
        }

        if (!current_user_can('activate_plugins')) {
            return;
        }

        echo '<div class="notice notice-warning"><p>';
        echo esc_html__('BuildSchema cần plugin WooCommerce được kích hoạt để có thể tạo Schema cho danh mục sản phẩm.', 'buildschema');
        echo '</p></div>';
    }

    /* =========================================================
     *  TRANG CÀI ĐẶT (SETTINGS)
     * ========================================================= */

    /**
     * Giá trị mặc định cho settings.
     */
    public function get_default_options()
    {
        return [
            'enabled'          => 'yes',
            'rating_mode'      => 'dynamic', // 'dynamic' | 'fixed' | 'dynamic_fallback'
            'fixed_rating'     => '5',
            'min_review_count' => '1', // Chỉ xuất aggregateRating nếu >= số review này
            'brand_taxonomy'   => 'product_brand',
            'default_price'    => '0', // Giá mặc định khi mảng giá sản phẩm trả về rỗng
        ];
    }

    /**
     * Lấy settings hiện tại (merge với default).
     */
    public function get_options()
    {
        $saved = get_option(BUILDSCHEMA_OPTION_KEY, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        return wp_parse_args($saved, $this->get_default_options());
    }

    /**
     * Đăng ký trang Settings dưới menu Settings.
     */
    public function register_settings_page()
    {
        add_options_page(
            __('BuildSchema', 'buildschema'),
            __('BuildSchema', 'buildschema'),
            'manage_options',
            'buildschema-settings',
            [$this, 'render_settings_page']
        );
    }

    /**
     * Đăng ký các option + field.
     */
    public function register_settings()
    {
        register_setting('buildschema_settings_group', BUILDSCHEMA_OPTION_KEY, [
            'sanitize_callback' => [$this, 'sanitize_options'],
        ]);

        add_settings_section(
            'buildschema_main_section',
            __('Cấu hình Schema cho danh mục sản phẩm', 'buildschema'),
            '__return_false',
            'buildschema-settings'
        );

        add_settings_field(
            'enabled',
            __('Bật/tắt Schema', 'buildschema'),
            [$this, 'field_enabled'],
            'buildschema-settings',
            'buildschema_main_section'
        );

        add_settings_field(
            'rating_mode',
            __('Cách tính điểm đánh giá (ratingValue)', 'buildschema'),
            [$this, 'field_rating_mode'],
            'buildschema-settings',
            'buildschema_main_section'
        );

        add_settings_field(
            'fixed_rating',
            __('Điểm đánh giá cố định', 'buildschema'),
            [$this, 'field_fixed_rating'],
            'buildschema-settings',
            'buildschema_main_section'
        );

        add_settings_field(
            'min_review_count',
            __('Số review tối thiểu để hiển thị aggregateRating', 'buildschema'),
            [$this, 'field_min_review_count'],
            'buildschema-settings',
            'buildschema_main_section'
        );

        add_settings_field(
            'brand_taxonomy',
            __('Taxonomy thương hiệu (brand)', 'buildschema'),
            [$this, 'field_brand_taxonomy'],
            'buildschema-settings',
            'buildschema_main_section'
        );

        add_settings_field(
            'default_price',
            __('Giá mặc định khi không có dữ liệu giá', 'buildschema'),
            [$this, 'field_default_price'],
            'buildschema-settings',
            'buildschema_main_section'
        );
    }

    /**
     * Làm sạch dữ liệu trước khi lưu.
     */
    public function sanitize_options($input)
    {
        $output = $this->get_default_options();

        $output['enabled']     = (isset($input['enabled']) && $input['enabled'] === 'yes') ? 'yes' : 'no';
        $allowed_modes = ['dynamic', 'fixed', 'dynamic_fallback'];
        $output['rating_mode'] = (isset($input['rating_mode']) && in_array($input['rating_mode'], $allowed_modes, true))
            ? $input['rating_mode']
            : 'dynamic';

        $fixed = isset($input['fixed_rating']) ? (float) $input['fixed_rating'] : 5;
        $output['fixed_rating'] = (string) max(0, min(5, $fixed));

        $min_reviews = isset($input['min_review_count']) ? (int) $input['min_review_count'] : 1;
        $output['min_review_count'] = (string) max(0, $min_reviews);

        $taxonomy = isset($input['brand_taxonomy']) ? sanitize_key($input['brand_taxonomy']) : 'product_brand';
        $output['brand_taxonomy'] = $taxonomy !== '' ? $taxonomy : 'product_brand';

        $default_price = isset($input['default_price']) ? (float) $input['default_price'] : 0;
        $output['default_price'] = (string) max(0, $default_price);

        return $output;
    }

    public function field_enabled()
    {
        $options = $this->get_options();
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[enabled]" value="yes" <?php checked($options['enabled'], 'yes'); ?> />
            <?php esc_html_e('Xuất Schema JSON-LD trên trang danh mục sản phẩm', 'buildschema'); ?>
        </label>
        <?php
    }

    public function field_rating_mode()
    {
        $options = $this->get_options();
        ?>
        <select name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[rating_mode]">
            <option value="dynamic" <?php selected($options['rating_mode'], 'dynamic'); ?>><?php esc_html_e('Tự động tính trung bình từ đánh giá sản phẩm', 'buildschema'); ?></option>
            <option value="fixed" <?php selected($options['rating_mode'], 'fixed'); ?>><?php esc_html_e('Dùng giá trị cố định', 'buildschema'); ?></option>
            <option value="dynamic_fallback" <?php selected($options['rating_mode'], 'dynamic_fallback'); ?>><?php esc_html_e('Ưu tiên trung bình, dùng cố định nếu không có đánh giá', 'buildschema'); ?></option>
        </select>
        <?php
    }

    public function field_fixed_rating()
    {
        $options = $this->get_options();
        ?>
        <input type="number" step="0.1" min="0" max="5" name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[fixed_rating]" value="<?php echo esc_attr($options['fixed_rating']); ?>" />
        <p class="description"><?php esc_html_e('Chỉ dùng khi chọn chế độ "Dùng giá trị cố định" ở trên.', 'buildschema'); ?></p>
        <?php
    }

    public function field_min_review_count()
    {
        $options = $this->get_options();
        ?>
        <input type="number" step="1" min="0" name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[min_review_count]" value="<?php echo esc_attr($options['min_review_count']); ?>" />
        <p class="description"><?php esc_html_e('Nếu tổng số review trong danh mục nhỏ hơn số này, khối aggregateRating sẽ không được xuất ra (tránh vi phạm chính sách Google về rich results).', 'buildschema'); ?></p>
        <?php
    }

    public function field_brand_taxonomy()
    {
        $options = $this->get_options();
        ?>
        <input type="text" name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[brand_taxonomy]" value="<?php echo esc_attr($options['brand_taxonomy']); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('Tên taxonomy dùng để lấy thương hiệu sản phẩm, mặc định là product_brand.', 'buildschema'); ?></p>
        <?php
    }

    public function field_default_price()
    {
        $options = $this->get_options();
        ?>
        <input type="number" step="0.01" min="0" name="<?php echo esc_attr(BUILDSCHEMA_OPTION_KEY); ?>[default_price]" value="<?php echo esc_attr($options['default_price']); ?>" class="small-text" />
        <p class="description"><?php esc_html_e('Giá sẽ được dùng cho lowPrice và highPrice trong schema khi không có sản phẩm nào có dữ liệu giá. Nhập 0 để bỏ qua xuất schema trong trường hợp này.', 'buildschema'); ?></p>
        <?php
    }

    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('BuildSchema - Cài đặt', 'buildschema'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('buildschema_settings_group');
                do_settings_sections('buildschema-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /* =========================================================
     *  SINH SCHEMA
     * ========================================================= */

    /**
     * In ra script JSON-LD trên trang danh mục sản phẩm WooCommerce.
     */
    public function output_product_category_schema()
    {
        if (!function_exists('is_product_category') || !function_exists('wc_get_products')) {
            return; // WooCommerce chưa active.
        }

        if (!is_product_category()) {
            return;
        }

        $options = $this->get_options();

        if ($options['enabled'] !== 'yes') {
            return;
        }

        $category = get_queried_object();

        if (!$category || !isset($category->slug)) {
            return;
        }

        $schema = $this->build_schema_for_category($category, $options);

        if (empty($schema)) {
            return;
        }

        /**
         * Cho phép các plugin/theme khác lọc schema trước khi in ra.
         */
        $schema = apply_filters('buildschema_product_category_schema', $schema, $category);

        echo "\n" . '<script type="application/ld+json" >' . "\n";
        echo wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        echo "\n" . '</script>' . "\n";
    }

    /**
     * Xây dựng mảng dữ liệu schema cho một danh mục sản phẩm.
     *
     * @param WP_Term $category
     * @param array   $options
     * @return array
     */
    private function build_schema_for_category($category, $options)
    {
        $product_ids = wc_get_products([
            'status'   => 'publish',
            'limit'    => -1,
            'category' => [$category->slug],
            'return'   => 'ids',
        ]);

        if (empty($product_ids)) {
            return [];
        }

        $prices        = [];
        $brands        = [];
        $review_count  = 0;
        $rating_total  = 0.0;
        $rating_weight = 0;

        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);

            if (!$product) {
                continue;
            }

            $price = $product->get_price();

            if ($price !== '' && is_numeric($price)) {
                $prices[] = (float) $price;
            }

            $product_review_count = (int) $product->get_review_count();
            $review_count += $product_review_count;

            if ($product_review_count > 0) {
                $rating_total  += (float) $product->get_average_rating() * $product_review_count;
                $rating_weight += $product_review_count;
            }

            $terms = wp_get_post_terms($product_id, $options['brand_taxonomy']);

            if (!is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $brands[] = $term->name;
                }
            }
        }

        if (empty($prices)) {
            $default_price = (float) $options['default_price'];
            $prices = [$default_price];
        }

        $brands = array_values(array_unique($brands));

        $category_url = get_term_link($category);

        if (is_wp_error($category_url)) {
            $category_url = home_url();
        }

        $description = function_exists('term_description') ? wp_strip_all_tags(term_description($category)) : '';

        $schema = [
            '@context'          => 'https://schema.org',
            '@id'               => $category_url . '#collection',
            '@type'             => 'Product',
            'url'               => $category_url,
            'name'              => function_exists('single_term_title') ? single_term_title('', false) : $category->name,
            'mainEntityOfPage'  => $category_url,
            'offers'            => [
                '@type'        => 'AggregateOffer',
                'lowPrice'     => min($prices),
                'highPrice'    => max($prices),
                'priceCurrency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
                'offerCount'   => count($product_ids),
                'availability' => 'https://schema.org/InStock',
                'seller'       => [
                    '@id' => home_url() . '#Organization',
                ],
            ],
        ];

        if ($description !== '') {
            $schema['description'] = $description;
        }

        // Tính ratingValue theo từng mode, điều kiện review_count tuỳ thuộc vào mode.
        $min_reviews          = (int) $options['min_review_count'];
        $mode                 = $options['rating_mode'];
        $rating_value         = 0;
        $display_review_count = $review_count;

        if ($mode === 'fixed') {
            // Luôn dùng điểm cố định, không phụ thuộc vào số review.
            $rating_value = (float) $options['fixed_rating'];
            // Không có review thực tế → dùng reviewCount = 1 để tránh giá trị 0.
            if ($review_count === 0) {
                $display_review_count = 1;
            }
        } elseif ($mode === 'dynamic_fallback') {
            // Ưu tiên trung bình động; nếu không có đánh giá nào thì dùng điểm cố định.
            if ($rating_weight > 0) {
                $rating_value = round($rating_total / $rating_weight, 1);
            } else {
                // Fallback sang điểm cố định, đặt reviewCount = 1.
                $rating_value         = (float) $options['fixed_rating'];
                $display_review_count = 1;
            }
        } else {
            // 'dynamic': chỉ xuất khi có đủ review tối thiểu.
            if ($review_count >= $min_reviews && $review_count > 0) {
                $rating_value = $rating_weight > 0 ? round($rating_total / $rating_weight, 1) : 0;
            }
        }

        if ($rating_value > 0) {
            $schema['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => $rating_value,
                'reviewCount' => $display_review_count,
            ];
        }

        if (!empty($brands)) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name'  => count($brands) === 1 ? $brands[0] : $brands,
            ];
        }

        return $schema;
    }
}

BuildSchema_Plugin::instance();
