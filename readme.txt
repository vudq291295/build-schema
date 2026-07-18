=== BuildSchema ===
Contributors: buildschema
Tags: schema, structured data, json-ld, woocommerce, seo
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tự động sinh Schema.org (JSON-LD) dạng Product/AggregateOffer cho các trang danh mục sản phẩm WooCommerce.

== Description ==

BuildSchema là plugin nhẹ, tập trung vào việc tạo dữ liệu có cấu trúc (structured data) dạng JSON-LD cho các trang danh mục sản phẩm (product_cat) trên các website sử dụng WooCommerce.

Tính năng chính:

* Tự động sinh khối `Product` + `AggregateOffer` cho từng trang danh mục sản phẩm, gồm giá thấp nhất/cao nhất, số lượng sản phẩm, tình trạng còn hàng.
* Tự động tính `aggregateRating` dựa trên đánh giá thực tế của sản phẩm trong danh mục (có thể chuyển sang giá trị cố định trong phần cài đặt).
* Tự động lấy danh sách thương hiệu (brand) từ taxonomy `product_brand` (có thể đổi sang taxonomy khác trong phần cài đặt).
* Có trang cài đặt riêng (Settings > BuildSchema) để bật/tắt và tuỳ chỉnh hành vi mà không cần sửa code.
* Có bộ lọc `buildschema_product_category_schema` để lập trình viên tuỳ biến sâu hơn trước khi schema được in ra.

== Installation ==

1. Tải plugin lên thư mục `/wp-content/plugins/buildschema`, hoặc cài trực tiếp qua trang Plugins của WordPress.
2. Kích hoạt plugin trong menu 'Plugins' của WordPress.
3. Đảm bảo plugin WooCommerce đã được cài đặt và kích hoạt.
4. Vào Settings > BuildSchema để tuỳ chỉnh cấu hình.

== Frequently Asked Questions ==

= Plugin này có cần WooCommerce không? =

Có. Plugin chỉ xuất schema trên các trang danh mục sản phẩm của WooCommerce (product_cat).

= Tôi có thể tuỳ biến schema bằng code không? =

Có, dùng filter `buildschema_product_category_schema`, ví dụ:

`
add_filter('buildschema_product_category_schema', function ($schema, $category) {
    $schema['image'] = 'https://example.com/category-image.jpg';
    return $schema;
}, 10, 2);
`

== Changelog ==

= 1.0.0 =
* Phát hành lần đầu.
