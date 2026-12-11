<?php
/**
 * 商城 Web 多语言翻译表与运行时管理器
 *
 * 仅服务于 Web 前台商品/分类/规格/服务标签展示叠加与后台/AI 翻译写入，
 * 不改动核心主表数据，不影响小程序端，并保护 SKU 原始匹配键不被翻译破坏。
 *
 * @package QilingShop
 * @since   2.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class QLS_Shop_Translations {

    /**
     * 允许的对象类型。
     */
    public const OBJECT_TYPES = ['product', 'category', 'product_attr', 'service_tag'];

    /**
     * 允许的 Web 前台 AJAX 动作白名单（仅这些 AJAX 请求叠加前端译文）。
     *
     * @var array<string,bool>
     */
    private const WEB_FRONTEND_AJAX_ACTIONS = [
        'qls_shop_filter_products'     => true,
        'qls_get_sku'                  => true,
        'qls_add_to_cart'              => true,
        'qls_update_cart'              => true,
        'qls_get_cart'                 => true,
        'qls_remove_from_cart'         => true,
        'qls_calculate_shipping'       => true,
        'qls_get_product_reviews'      => true,
        'qls_assist_help_campaign'     => true,
        'qls_group_get_detail'         => true,
    ];

    /**
     * 单例实例。
     *
     * @var QLS_Shop_Translations|null
     */
    private static $instance = null;

    /**
     * 暂停叠加深度计数（写入/读取原始数据时临时置为 >0）。
     *
     * @var int
     */
    private static $suspend_depth = 0;

    /**
     * 请求级译文缓存：[lang][object_type][object_id] => array|null。
     *
     * @var array<string,array<string,array<int,array<string,mixed>|null>>>
     */
    private $runtime_cache = [];

    /**
     * 当前表是否存在缓存。
     *
     * @var bool|null
     */
    private $table_exists_cache = null;

    /**
     * 数据库实例。
     *
     * @var QLS_Shop_Database
     */
    private $db;

    /**
     * 获取单例实例。
     *
     * @return QLS_Shop_Translations
     */
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * 构造函数。
     */
    private function __construct() {
        $this->db = QLS_Shop_Database::instance();
    }

    /**
     * 在禁用前端翻译叠加的上下文中执行回调（保证写入或后台/AI 读取拿到的永远是原始数据）。
     *
     * @param callable $callback 回调函数。
     * @return mixed
     */
    public function without_overlay(callable $callback) {
        self::$suspend_depth++;
        try {
            return $callback();
        } finally {
            self::$suspend_depth = max(0, self::$suspend_depth - 1);
        }
    }

    /**
     * 检查翻译表是否已存在。
     *
     * @return bool
     */
    public function table_exists() {
        if ($this->table_exists_cache !== null) {
            return $this->table_exists_cache;
        }

        $wpdb = $this->db->get_wpdb();
        $table = $this->db->get_table('translations');
        if ($table === '') {
            $this->table_exists_cache = false;
            return false;
        }

        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        $this->table_exists_cache = ($found === $table);
        return $this->table_exists_cache;
    }

    /**
     * 重置表存在检查缓存（升级完成后调用）。
     *
     * @return void
     */
    public function reset_table_cache() {
        $this->table_exists_cache = null;
        $this->runtime_cache = [];
    }

    /**
     * 规范化语言代码（保留短横线如 zh-tw）。
     *
     * @param string $lang 语言代码。
     * @return string
     */
    public function normalize_lang($lang) {
        $lang = strtolower(trim((string) $lang));
        if ($lang === '') {
            return '';
        }
        $lang = str_replace('_', '-', $lang);
        $lang = preg_replace('/[^a-z0-9-]/', '', $lang);
        return substr((string) $lang, 0, 20);
    }

    /**
     * 规范化对象类型。
     *
     * @param string $object_type 对象类型。
     * @return string
     */
    public function normalize_object_type($object_type) {
        $object_type = sanitize_key((string) $object_type);
        return in_array($object_type, self::OBJECT_TYPES, true) ? $object_type : '';
    }

    /**
     * 是否开启了主题多语言内容模式。
     *
     * @return bool
     */
    public function is_theme_multilingual_enabled() {
        if (function_exists('developer_starter_is_multilingual_content_mode')) {
            return (bool) developer_starter_is_multilingual_content_mode();
        }
        return false;
    }

    /**
     * 获取默认源语言代码。
     *
     * @return string
     */
    public function get_default_lang() {
        if (function_exists('developer_starter_get_multilingual_default_lang')) {
            $default = $this->normalize_lang((string) developer_starter_get_multilingual_default_lang());
            if ($default !== '') {
                return $default;
            }
        }
        return 'zh';
    }

    /**
     * 获取可用语言定义（优先从主题多语言配置读取）。
     *
     * @return array<string,array<string,string>>
     */
    public function get_available_languages() {
        if (function_exists('developer_starter_get_multilingual_languages')) {
            $langs = developer_starter_get_multilingual_languages();
            if (is_array($langs) && !empty($langs)) {
                $normalized = [];
                foreach ($langs as $code => $item) {
                    $key = $this->normalize_lang((string) $code);
                    if ($key === '') {
                        continue;
                    }
                    $label = is_array($item) ? (string) ($item['name'] ?? $item['label'] ?? $key) : (string) $item;
                    $locale = is_array($item) ? (string) ($item['locale'] ?? '') : '';
                    $normalized[$key] = [
                        'code'   => $key,
                        'name'   => $label !== '' ? $label : $key,
                        'locale' => $locale,
                    ];
                }
                if (!empty($normalized)) {
                    return $normalized;
                }
            }
        }

        return [
            'zh'    => ['code' => 'zh', 'name' => __('简体中文', 'qilingshop'), 'locale' => 'zh_CN'],
            'en'    => ['code' => 'en', 'name' => 'English', 'locale' => 'en_US'],
            'jp'    => ['code' => 'jp', 'name' => '日本語', 'locale' => 'ja'],
            'ko'    => ['code' => 'ko', 'name' => '한국어', 'locale' => 'ko_KR'],
            'fr'    => ['code' => 'fr', 'name' => 'Français', 'locale' => 'fr_FR'],
            'de'    => ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE'],
            'es'    => ['code' => 'es', 'name' => 'Español', 'locale' => 'es_ES'],
            'zh-tw' => ['code' => 'zh-tw', 'name' => '繁體中文', 'locale' => 'zh_TW'],
        ];
    }

    /**
     * 获取当前 Web 请求激活的前台非默认目标语言；不满足条件时返回空字符串。
     *
     * @return string
     */
    public function get_active_frontend_lang() {
        if (self::$suspend_depth > 0) {
            return '';
        }

        if ((defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_CRON') && DOING_CRON) || (defined('WP_CLI') && WP_CLI)) {
            return '';
        }

        $is_ajax = function_exists('wp_doing_ajax') ? wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX);
        if (is_admin() && !$is_ajax) {
            return '';
        }

        if ($is_ajax) {
            $action = isset($_REQUEST['action']) ? sanitize_key((string) wp_unslash($_REQUEST['action'])) : '';
            if ($action === '' || empty(self::WEB_FRONTEND_AJAX_ACTIONS[$action])) {
                return '';
            }
        }

        if (!$this->is_theme_multilingual_enabled()) {
            return '';
        }

        $lang = '';
        if ($is_ajax) {
            $req_lang = '';
            if (isset($_REQUEST['qls_lang'])) {
                $req_lang = $this->normalize_lang((string) wp_unslash($_REQUEST['qls_lang']));
            } elseif (isset($_REQUEST['lang'])) {
                $req_lang = $this->normalize_lang((string) wp_unslash($_REQUEST['lang']));
            }

            if ($req_lang !== '') {
                $available = $this->get_available_languages();
                if (isset($available[$req_lang])) {
                    $lang = $req_lang;
                }
            }
        }

        if ($lang === '' && function_exists('developer_starter_get_current_frontend_lang')) {
            $lang = $this->normalize_lang((string) developer_starter_get_current_frontend_lang());
        }

        $default_lang = $this->get_default_lang();
        if ($lang === '' || $lang === $default_lang) {
            return '';
        }

        return $lang;
    }

    /**
     * 当前是否为激活状态的前台 Web 译文叠加上下文。
     *
     * @return bool
     */
    public function should_apply_frontend_translation() {
        return $this->get_active_frontend_lang() !== '' && $this->table_exists();
    }

    /**
     * 批量预加载译文到请求级内存缓存，避免列表/菜单 N+1 查询。
     *
     * @param string     $object_type    对象类型。
     * @param array<int> $object_ids     ID 数组。
     * @param string     $lang           语言代码。
     * @param bool       $published_only 是否仅读取已发布状态。
     * @return void
     */
    public function preload($object_type, array $object_ids, $lang, $published_only = true) {
        $object_type = $this->normalize_object_type($object_type);
        $lang = $this->normalize_lang($lang);
        if ($object_type === '' || $lang === '' || empty($object_ids) || !$this->table_exists()) {
            return;
        }

        $cache_bucket = $published_only ? $lang : ($lang . '__all');
        if (!isset($this->runtime_cache[$cache_bucket][$object_type])) {
            $this->runtime_cache[$cache_bucket][$object_type] = [];
        }

        $missing_ids = [];
        foreach ($object_ids as $oid) {
            $oid = (int) $oid;
            if ($oid > 0 && !array_key_exists($oid, $this->runtime_cache[$cache_bucket][$object_type])) {
                $missing_ids[$oid] = $oid;
            }
        }

        if (empty($missing_ids)) {
            return;
        }

        $wpdb = $this->db->get_wpdb();
        $table = $this->db->get_table('translations');
        $placeholders = implode(', ', array_fill(0, count($missing_ids), '%d'));
        $params = array_merge([$object_type, $lang], array_values($missing_ids));

        $status_sql = '';
        if ($published_only) {
            $status_sql = ' AND status = %s';
            $params[] = 'published';
        }

        $sql = "SELECT id, object_type, object_id, lang, source_hash, payload, status, updated_at
                FROM {$table}
                WHERE object_type = %s
                  AND lang = %s
                  AND object_id IN ({$placeholders}){$status_sql}";

        $rows = $wpdb->get_results($wpdb->prepare($sql, $params));

        foreach ($missing_ids as $mid) {
            $this->runtime_cache[$cache_bucket][$object_type][$mid] = null;
        }

        foreach ((array) $rows as $row) {
            $oid = (int) $row->object_id;
            $decoded = $this->decode_row_payload($row);
            $this->runtime_cache[$cache_bucket][$object_type][$oid] = $decoded;
        }
    }

    /**
     * 获取单条译文记录（已解码 payload）。
     *
     * @param string $object_type    对象类型。
     * @param int    $object_id      对象 ID。
     * @param string $lang           语言代码。
     * @param bool   $published_only 是否仅读取已发布状态。
     * @return array<string,mixed>|null
     */
    public function get_translation($object_type, $object_id, $lang, $published_only = true) {
        $object_type = $this->normalize_object_type($object_type);
        $object_id = (int) $object_id;
        $lang = $this->normalize_lang($lang);

        if ($object_type === '' || $object_id <= 0 || $lang === '' || !$this->table_exists()) {
            return null;
        }

        $cache_bucket = $published_only ? $lang : ($lang . '__all');
        if (isset($this->runtime_cache[$cache_bucket][$object_type]) && array_key_exists($object_id, $this->runtime_cache[$cache_bucket][$object_type])) {
            return $this->runtime_cache[$cache_bucket][$object_type][$object_id];
        }

        $this->preload($object_type, [$object_id], $lang, $published_only);
        return $this->runtime_cache[$cache_bucket][$object_type][$object_id] ?? null;
    }

    /**
     * 获取某对象下所有语言的译文（供后台编辑抽屉/AI 管理器读取）。
     *
     * @param string $object_type 对象类型。
     * @param int    $object_id   对象 ID。
     * @return array<string,array<string,mixed>>
     */
    public function get_translations_for_object($object_type, $object_id) {
        $object_type = $this->normalize_object_type($object_type);
        $object_id = (int) $object_id;
        if ($object_type === '' || $object_id <= 0 || !$this->table_exists()) {
            return [];
        }

        $wpdb = $this->db->get_wpdb();
        $table = $this->db->get_table('translations');
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, object_type, object_id, lang, source_hash, payload, status, updated_at
                 FROM {$table}
                 WHERE object_type = %s AND object_id = %d
                 ORDER BY id ASC",
                $object_type,
                $object_id
            )
        );

        $map = [];
        foreach ((array) $rows as $row) {
            $decoded = $this->decode_row_payload($row);
            if ($decoded !== null) {
                $map[$decoded['lang']] = $decoded;
            }
        }

        return $map;
    }

    /**
     * 解码单行译文记录。
     *
     * @param object $row 数据库行。
     * @return array<string,mixed>|null
     */
    private function decode_row_payload($row) {
        if (!is_object($row)) {
            return null;
        }

        $payload = [];
        if (!empty($row->payload)) {
            $parsed = json_decode((string) $row->payload, true);
            if (is_array($parsed)) {
                $payload = $parsed;
            }
        }

        return [
            'id'          => (int) ($row->id ?? 0),
            'object_type' => (string) ($row->object_type ?? ''),
            'object_id'   => (int) ($row->object_id ?? 0),
            'lang'        => $this->normalize_lang((string) ($row->lang ?? '')),
            'source_hash' => (string) ($row->source_hash ?? ''),
            'status'      => (string) ($row->status ?? 'published'),
            'updated_at'  => (string) ($row->updated_at ?? ''),
            'payload'     => $payload,
        ];
    }

    /**
     * 新增或更新译文（合同接口：qilingaitranslator 与商城手工编辑共用）。
     *
     * @param string               $object_type 对象类型。
     * @param int                  $object_id   对象 ID。
     * @param string               $lang        目标语言代码。
     * @param array<string,mixed>  $payload     译文字段数据。
     * @param string               $status      published|draft。
     * @param string               $source_hash 源内容哈希（可选，留空自动计算）。
     * @param int                  $user_id     操作人 ID。
     * @return bool
     */
    public function upsert_translation($object_type, $object_id, $lang, array $payload, $status = 'published', $source_hash = '', $user_id = 0) {
        $object_type = $this->normalize_object_type($object_type);
        $object_id = (int) $object_id;
        $lang = $this->normalize_lang($lang);

        if ($object_type === '' || $object_id <= 0 || $lang === '' || $lang === $this->get_default_lang()) {
            return false;
        }

        if (!$this->table_exists() && class_exists('QLS_Shop_Activator')) {
            QLS_Shop_Activator::ensure_translations_schema();
            $this->reset_table_cache();
        }

        if (!$this->table_exists()) {
            return false;
        }

        $sanitized_payload = $this->sanitize_payload_for_type($object_type, $payload);
        $status = in_array($status, ['published', 'draft'], true) ? $status : 'published';
        $user_id = $user_id > 0 ? (int) $user_id : (int) get_current_user_id();

        if ($source_hash === '') {
            $snapshot = $this->get_source_snapshot($object_type, $object_id);
            $source_hash = is_array($snapshot) ? (string) ($snapshot['source_hash'] ?? '') : '';
        }

        $wpdb = $this->db->get_wpdb();
        $table = $this->db->get_table('translations');
        $json_payload = wp_json_encode($sanitized_payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($json_payload)) {
            return false;
        }

        $now = current_time('mysql');
        $existing_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE object_type = %s AND object_id = %d AND lang = %s LIMIT 1",
                $object_type,
                $object_id,
                $lang
            )
        );

        if ($existing_id > 0) {
            $updated = $wpdb->update(
                $table,
                [
                    'source_hash' => substr(sanitize_text_field((string) $source_hash), 0, 64),
                    'payload'     => $json_payload,
                    'status'      => $status,
                    'updated_by'  => $user_id,
                    'updated_at'  => $now,
                ],
                ['id' => $existing_id],
                ['%s', '%s', '%s', '%d', '%s'],
                ['%d']
            );
            $ok = $updated !== false;
        } else {
            $inserted = $wpdb->insert(
                $table,
                [
                    'object_type' => $object_type,
                    'object_id'   => $object_id,
                    'lang'        => $lang,
                    'source_hash' => substr(sanitize_text_field((string) $source_hash), 0, 64),
                    'payload'     => $json_payload,
                    'status'      => $status,
                    'updated_by'  => $user_id,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ],
                ['%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s']
            );
            $ok = $inserted !== false;
        }

        if ($ok) {
            unset($this->runtime_cache[$lang][$object_type][$object_id]);
            unset($this->runtime_cache[$lang . '__all'][$object_type][$object_id]);
        }

        return $ok;
    }

    /**
     * 删除译文记录。
     *
     * @param string $object_type 对象类型。
     * @param int    $object_id   对象 ID。
     * @param string $lang        指定语言；留空则删除该对象的全部译文。
     * @return bool
     */
    public function delete_translation($object_type, $object_id, $lang = '') {
        $object_type = $this->normalize_object_type($object_type);
        $object_id = (int) $object_id;
        if ($object_type === '' || $object_id <= 0 || !$this->table_exists()) {
            return false;
        }

        $wpdb = $this->db->get_wpdb();
        $table = $this->db->get_table('translations');
        $lang = $this->normalize_lang($lang);

        if ($lang !== '') {
            $result = $wpdb->delete(
                $table,
                [
                    'object_type' => $object_type,
                    'object_id'   => $object_id,
                    'lang'        => $lang,
                ],
                ['%s', '%d', '%s']
            );
            unset($this->runtime_cache[$lang][$object_type][$object_id]);
            unset($this->runtime_cache[$lang . '__all'][$object_type][$object_id]);
        } else {
            $result = $wpdb->delete(
                $table,
                [
                    'object_type' => $object_type,
                    'object_id'   => $object_id,
                ],
                ['%s', '%d']
            );
            $this->runtime_cache = [];
        }

        return $result !== false;
    }

    /**
     * 按对象类型清洗写入的 payload 结构。
     *
     * @param string              $object_type 对象类型。
     * @param array<string,mixed> $payload     原始提交负载。
     * @return array<string,mixed>
     */
    private function sanitize_payload_for_type($object_type, array $payload) {
        if ($object_type === 'product') {
            $clean_params = [];
            if (!empty($payload['params']) && is_array($payload['params'])) {
                foreach ($payload['params'] as $param) {
                    if (!is_array($param)) {
                        continue;
                    }
                    $name = sanitize_text_field((string) ($param['name'] ?? ''));
                    $value = sanitize_text_field((string) ($param['value'] ?? ''));
                    if ($name !== '' || $value !== '') {
                        $clean_params[] = ['name' => $name, 'value' => $value];
                    }
                }
            }

            $clean_tags = [];
            if (!empty($payload['tags']) && is_array($payload['tags'])) {
                foreach ($payload['tags'] as $tag_name) {
                    $tag_text = sanitize_text_field((string) $tag_name);
                    if ($tag_text !== '') {
                        $clean_tags[] = $tag_text;
                    }
                }
            }

            return [
                'title'    => sanitize_text_field((string) ($payload['title'] ?? '')),
                'subtitle' => sanitize_text_field((string) ($payload['subtitle'] ?? '')),
                'content'  => wp_kses_post((string) ($payload['content'] ?? '')),
                'brand'    => sanitize_text_field((string) ($payload['brand'] ?? '')),
                'model'    => sanitize_text_field((string) ($payload['model'] ?? '')),
                'params'   => $clean_params,
                'tags'     => $clean_tags,
            ];
        }

        if ($object_type === 'category') {
            return [
                'name'         => sanitize_text_field((string) ($payload['name'] ?? '')),
                'description'  => sanitize_textarea_field((string) ($payload['description'] ?? '')),
                'seo_keywords' => sanitize_text_field((string) ($payload['seo_keywords'] ?? '')),
            ];
        }

        if ($object_type === 'service_tag') {
            return [
                'name' => sanitize_text_field((string) ($payload['name'] ?? '')),
            ];
        }

        if ($object_type === 'product_attr') {
            $attributes = [];
            if (!empty($payload['attributes']) && is_array($payload['attributes'])) {
                foreach ($payload['attributes'] as $attr_id => $attr_item) {
                    $attr_key = (string) (int) $attr_id;
                    if ((int) $attr_id <= 0 || !is_array($attr_item)) {
                        continue;
                    }

                    $values_clean = [];
                    if (!empty($attr_item['values']) && is_array($attr_item['values'])) {
                        foreach ($attr_item['values'] as $val_id => $val_item) {
                            $val_key = (string) (int) $val_id;
                            if ((int) $val_id <= 0 || !is_array($val_item)) {
                                continue;
                            }
                            $versions_clean = [];
                            if (!empty($val_item['versions']) && is_array($val_item['versions'])) {
                                foreach ($val_item['versions'] as $raw_ver => $trans_ver) {
                                    $raw_ver_str = (string) $raw_ver;
                                    if ($raw_ver_str === '') {
                                        continue;
                                    }
                                    $versions_clean[$raw_ver_str] = sanitize_text_field((string) $trans_ver);
                                }
                            }
                            $values_clean[$val_key] = [
                                'value'     => sanitize_text_field((string) ($val_item['value'] ?? '')),
                                'raw_value' => sanitize_text_field((string) ($val_item['raw_value'] ?? '')),
                                'versions'  => $versions_clean,
                            ];
                        }
                    }

                    $attributes[$attr_key] = [
                        'name'     => sanitize_text_field((string) ($attr_item['name'] ?? '')),
                        'raw_name' => sanitize_text_field((string) ($attr_item['raw_name'] ?? '')),
                        'values'   => $values_clean,
                    ];
                }
            }

            $by_raw_name = [];
            if (!empty($payload['by_raw_name']) && is_array($payload['by_raw_name'])) {
                foreach ($payload['by_raw_name'] as $rk => $tv) {
                    $rk_str = (string) $rk;
                    if ($rk_str !== '') {
                        $by_raw_name[$rk_str] = sanitize_text_field((string) $tv);
                    }
                }
            }

            $by_raw_value = [];
            if (!empty($payload['by_raw_value']) && is_array($payload['by_raw_value'])) {
                foreach ($payload['by_raw_value'] as $rk => $tv) {
                    $rk_str = (string) $rk;
                    if ($rk_str !== '') {
                        $by_raw_value[$rk_str] = sanitize_text_field((string) $tv);
                    }
                }
            }

            return [
                'attributes'   => $attributes,
                'by_raw_name'  => $by_raw_name,
                'by_raw_value' => $by_raw_value,
            ];
        }

        return [];
    }

    /**
     * 对单个商品对象应用译文叠加（克隆对象，绝不污染 wp_cache 中的原对象）。
     *
     * @param object|null $product 商品对象。
     * @param string      $lang    可选指定语言；留空则自动检测当前 Web 语言。
     * @return object|null
     */
    public function apply_product_overlay($product, $lang = '') {
        if (!is_object($product) || empty($product->id)) {
            return $product;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $product;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $product;
        }

        $record = $this->get_translation('product', (int) $product->id, $lang, true);
        if (!$record || empty($record['payload']) || !is_array($record['payload'])) {
            return $product;
        }

        $payload = $record['payload'];
        $cloned = clone $product;

        // 保留原始标题供需要时比对
        if (!isset($cloned->raw_title)) {
            $cloned->raw_title = (string) ($cloned->title ?? '');
        }

        foreach (['title', 'subtitle', 'content', 'brand', 'model'] as $field) {
            if (isset($payload[$field]) && is_string($payload[$field]) && trim($payload[$field]) !== '') {
                $cloned->$field = $payload[$field];
            }
        }

        if (!empty($payload['params']) && is_array($payload['params']) && !empty($cloned->params) && is_array($cloned->params)) {
            $new_params = [];
            foreach ($cloned->params as $idx => $orig_param) {
                if (!is_array($orig_param)) {
                    continue;
                }
                $trans_param = $payload['params'][$idx] ?? null;
                $new_params[] = [
                    'name'  => (is_array($trans_param) && trim((string) ($trans_param['name'] ?? '')) !== '') ? (string) $trans_param['name'] : ($orig_param['name'] ?? ''),
                    'value' => (is_array($trans_param) && trim((string) ($trans_param['value'] ?? '')) !== '') ? (string) $trans_param['value'] : ($orig_param['value'] ?? ''),
                ];
            }
            $cloned->params = $new_params;
        }

        $cloned->qls_translated_lang = $lang;
        return $cloned;
    }

    /**
     * 批量对商品集合应用译文叠加（先 preload 避免 N+1）。
     *
     * @param array<int,object> $products 商品列表。
     * @param string            $lang     可选语言。
     * @return array<int,object>
     */
    public function apply_product_list_overlay(array $products, $lang = '') {
        if (empty($products)) {
            return $products;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $products;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $products;
        }

        $ids = [];
        foreach ($products as $p) {
            if (is_object($p) && !empty($p->id)) {
                $ids[] = (int) $p->id;
            }
        }
        $this->preload('product', $ids, $lang, true);

        $result = [];
        foreach ($products as $k => $p) {
            $result[$k] = $this->apply_product_overlay($p, $lang);
        }
        return $result;
    }

    /**
     * 对单个分类应用译文叠加（克隆对象，包含子级递归）。
     *
     * @param object|null $category 分类对象。
     * @param string      $lang     可选语言。
     * @return object|null
     */
    public function apply_category_overlay($category, $lang = '') {
        if (!is_object($category) || empty($category->id)) {
            return $category;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $category;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $category;
        }

        $cloned = clone $category;
        $record = $this->get_translation('category', (int) $cloned->id, $lang, true);
        if ($record && !empty($record['payload']) && is_array($record['payload'])) {
            $payload = $record['payload'];
            if (!isset($cloned->raw_name)) {
                $cloned->raw_name = (string) ($cloned->name ?? '');
            }
            foreach (['name', 'description', 'seo_keywords'] as $field) {
                if (isset($payload[$field]) && is_string($payload[$field]) && trim($payload[$field]) !== '') {
                    $cloned->$field = $payload[$field];
                }
            }
            $cloned->qls_translated_lang = $lang;
        }

        if (!empty($cloned->children) && is_array($cloned->children)) {
            $cloned->children = $this->apply_category_list_overlay($cloned->children, $lang);
        }

        return $cloned;
    }

    /**
     * 批量对分类树/分类列表应用译文叠加。
     *
     * @param array<int,object> $categories 分类数组。
     * @param string            $lang       可选语言。
     * @return array<int,object>
     */
    public function apply_category_list_overlay(array $categories, $lang = '') {
        if (empty($categories)) {
            return $categories;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $categories;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $categories;
        }

        $ids = [];
        $this->collect_category_ids_recursive($categories, $ids);
        $this->preload('category', $ids, $lang, true);

        $result = [];
        foreach ($categories as $k => $cat) {
            $result[$k] = $this->apply_category_overlay($cat, $lang);
        }
        return $result;
    }

    /**
     * 递归收集分类树全部 ID 供一次性预加载。
     *
     * @param array<int,object> $categories 分类数组。
     * @param array<int>        $ids        输出 ID 引用。
     * @return void
     */
    private function collect_category_ids_recursive(array $categories, array &$ids) {
        foreach ($categories as $cat) {
            if (!is_object($cat)) {
                continue;
            }
            if (!empty($cat->id)) {
                $ids[] = (int) $cat->id;
            }
            if (!empty($cat->children) && is_array($cat->children)) {
                $this->collect_category_ids_recursive($cat->children, $ids);
            }
        }
    }

    /**
     * 对服务标签列表应用译文叠加（克隆对象）。
     *
     * @param array<int,object> $tags 服务标签对象列表。
     * @param string            $lang 可选语言。
     * @return array<int,object>
     */
    public function apply_service_tags_overlay(array $tags, $lang = '') {
        if (empty($tags)) {
            return $tags;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $tags;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $tags;
        }

        $ids = [];
        foreach ($tags as $tag) {
            if (is_object($tag) && !empty($tag->id)) {
                $ids[] = (int) $tag->id;
            }
        }
        $this->preload('service_tag', $ids, $lang, true);

        $result = [];
        foreach ($tags as $k => $tag) {
            if (!is_object($tag) || empty($tag->id)) {
                $result[$k] = $tag;
                continue;
            }
            $cloned = clone $tag;
            $record = $this->get_translation('service_tag', (int) $cloned->id, $lang, true);
            if ($record && !empty($record['payload']['name']) && is_string($record['payload']['name'])) {
                if (!isset($cloned->raw_name)) {
                    $cloned->raw_name = (string) ($cloned->name ?? '');
                }
                $cloned->name = $record['payload']['name'];
            }
            $result[$k] = $cloned;
        }

        return $result;
    }

    /**
     * 对商品特色标签集合应用译文叠加（从商品 payload['tags'] 按序号覆盖）。
     *
     * @param int               $product_id 商品 ID。
     * @param array<int,object> $tags       特色标签列表。
     * @param string            $lang       可选语言。
     * @return array<int,object>
     */
    public function apply_product_feature_tags_overlay($product_id, array $tags, $lang = '') {
        $product_id = (int) $product_id;
        if ($product_id <= 0 || empty($tags)) {
            return $tags;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $tags;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $tags;
        }

        $record = $this->get_translation('product', $product_id, $lang, true);
        $trans_tags = ($record && !empty($record['payload']['tags']) && is_array($record['payload']['tags'])) ? $record['payload']['tags'] : [];
        if (empty($trans_tags)) {
            return $tags;
        }

        $result = [];
        $index = 0;
        foreach ($tags as $k => $tag) {
            if (!is_object($tag)) {
                $result[$k] = $tag;
                $index++;
                continue;
            }
            $cloned = clone $tag;
            if (isset($trans_tags[$index]) && is_string($trans_tags[$index]) && trim($trans_tags[$index]) !== '') {
                $cloned->name = $trans_tags[$index];
            }
            $result[$k] = $cloned;
            $index++;
        }

        return $result;
    }

    /**
     * 对商品规格集合应用译文叠加，同时强制保留 raw_name / raw_value / version_labels
     * 以保护前台 SKU 匹配（data-attr / data-value / data-version 与 sku->attr_values 始终使用原始键）。
     *
     * @param int               $product_id 商品 ID。
     * @param array<int,object> $attributes 规格数组。
     * @param string            $lang       可选语言。
     * @return array<int,object>
     */
    public function apply_product_attributes_overlay($product_id, array $attributes, $lang = '') {
        $product_id = (int) $product_id;
        if ($product_id <= 0 || empty($attributes)) {
            return $attributes;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $attributes;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        $record = ($lang !== '' && $lang !== $this->get_default_lang())
            ? $this->get_translation('product_attr', $product_id, $lang, true)
            : null;
        $payload = ($record && !empty($record['payload']) && is_array($record['payload'])) ? $record['payload'] : [];

        $attr_map = isset($payload['attributes']) && is_array($payload['attributes']) ? $payload['attributes'] : [];
        $raw_name_map = isset($payload['by_raw_name']) && is_array($payload['by_raw_name']) ? $payload['by_raw_name'] : [];
        $raw_value_map = isset($payload['by_raw_value']) && is_array($payload['by_raw_value']) ? $payload['by_raw_value'] : [];

        $overlaid = [];
        foreach ($attributes as $attr) {
            if (!is_object($attr)) {
                continue;
            }
            $cloned_attr = clone $attr;
            $raw_attr_name = (string) ($cloned_attr->raw_name ?? $cloned_attr->name ?? '');
            $cloned_attr->raw_name = $raw_attr_name;

            $attr_id_key = (string) (int) ($cloned_attr->id ?? 0);
            $attr_trans = isset($attr_map[$attr_id_key]) && is_array($attr_map[$attr_id_key]) ? $attr_map[$attr_id_key] : [];

            $display_attr_name = '';
            if (!empty($attr_trans['name']) && is_string($attr_trans['name'])) {
                $display_attr_name = $attr_trans['name'];
            } elseif (isset($raw_name_map[$raw_attr_name]) && is_string($raw_name_map[$raw_attr_name]) && trim($raw_name_map[$raw_attr_name]) !== '') {
                $display_attr_name = $raw_name_map[$raw_attr_name];
            }
            if ($display_attr_name !== '') {
                $cloned_attr->name = $display_attr_name;
            }

            $val_map = isset($attr_trans['values']) && is_array($attr_trans['values']) ? $attr_trans['values'] : [];
            $new_values = [];
            foreach ((array) ($cloned_attr->values ?? []) as $val) {
                if (!is_object($val)) {
                    continue;
                }
                $cloned_val = clone $val;
                $raw_val_str = (string) ($cloned_val->raw_value ?? $cloned_val->value ?? '');
                $cloned_val->raw_value = $raw_val_str;

                $val_id_key = (string) (int) ($cloned_val->id ?? 0);
                $val_trans = isset($val_map[$val_id_key]) && is_array($val_map[$val_id_key]) ? $val_map[$val_id_key] : [];

                $display_val = '';
                if (!empty($val_trans['value']) && is_string($val_trans['value'])) {
                    $display_val = $val_trans['value'];
                } elseif (isset($raw_value_map[$raw_attr_name . '||' . $raw_val_str])) {
                    $display_val = (string) $raw_value_map[$raw_attr_name . '||' . $raw_val_str];
                }
                if ($display_val !== '') {
                    $cloned_val->value = $display_val;
                }

                // 版本保持原始 key 在 versions 中用于 SKU 匹配，另建 version_labels 供展示
                $ver_labels = [];
                $ver_trans_map = isset($val_trans['versions']) && is_array($val_trans['versions']) ? $val_trans['versions'] : [];
                foreach ((array) ($cloned_val->versions ?? []) as $ver_item) {
                    $ver_raw = is_array($ver_item) ? (string) ($ver_item['key'] ?? $ver_item['label'] ?? '') : (string) $ver_item;
                    if ($ver_raw === '') {
                        continue;
                    }
                    $ver_labels[$ver_raw] = (isset($ver_trans_map[$ver_raw]) && trim((string) $ver_trans_map[$ver_raw]) !== '')
                        ? (string) $ver_trans_map[$ver_raw]
                        : $ver_raw;
                }
                $cloned_val->version_labels = $ver_labels;

                $new_values[] = $cloned_val;
            }
            $cloned_attr->values = $new_values;
            $overlaid[] = $cloned_attr;
        }

        return $overlaid;
    }

    /**
     * 将已翻译的商品/规格文本叠加到购物车展示对象上，但不改变写入会话的原始 attrs。
     *
     * @param array<string,mixed> $raw_attrs    购物车行里存储的原始 attrs。
     * @param int                 $product_id   商品 ID。
     * @param string              $lang         目标语言。
     * @return array<string,string>             格式化展示键 => 展示值。
     */
    public function translate_cart_attrs_for_display(array $raw_attrs, $product_id, $lang = '') {
        if (empty($raw_attrs) || (int) $product_id <= 0) {
            return $raw_attrs;
        }

        if ($lang === '') {
            if (!$this->should_apply_frontend_translation()) {
                return $raw_attrs;
            }
            $lang = $this->get_active_frontend_lang();
        } else {
            $lang = $this->normalize_lang($lang);
        }

        if ($lang === '' || $lang === $this->get_default_lang()) {
            return $raw_attrs;
        }

        $record = $this->get_translation('product_attr', (int) $product_id, $lang, true);
        $payload = ($record && !empty($record['payload']) && is_array($record['payload'])) ? $record['payload'] : [];
        if (empty($payload)) {
            return $raw_attrs;
        }

        $attr_name_lookup = isset($payload['by_raw_name']) && is_array($payload['by_raw_name']) ? $payload['by_raw_name'] : [];
        $attr_val_lookup = isset($payload['by_raw_value']) && is_array($payload['by_raw_value']) ? $payload['by_raw_value'] : [];
        $ver_lookup = [];

        if (!empty($payload['attributes']) && is_array($payload['attributes'])) {
            foreach ($payload['attributes'] as $attr_item) {
                $rn = (string) ($attr_item['raw_name'] ?? '');
                $tn = (string) ($attr_item['name'] ?? '');
                if ($rn !== '' && $tn !== '' && !isset($attr_name_lookup[$rn])) {
                    $attr_name_lookup[$rn] = $tn;
                }
                foreach ((array) ($attr_item['values'] ?? []) as $val_item) {
                    $rv = (string) ($val_item['raw_value'] ?? '');
                    $tv = (string) ($val_item['value'] ?? '');
                    if ($rn !== '' && $rv !== '' && $tv !== '' && !isset($attr_val_lookup[$rn . '||' . $rv])) {
                        $attr_val_lookup[$rn . '||' . $rv] = $tv;
                    }
                    foreach ((array) ($val_item['versions'] ?? []) as $rver => $tver) {
                        if ($rn !== '' && $rv !== '' && $rver !== '' && $tver !== '') {
                            $ver_lookup[$rn . '||' . $rv . ' ' . $rver] = ($tv !== '' ? $tv : $rv) . ' ' . $tver;
                        }
                    }
                }
            }
        }

        $display = [];
        foreach ($raw_attrs as $raw_k => $raw_v) {
            $raw_k_str = (string) $raw_k;
            $raw_v_str = (string) $raw_v;
            $disp_k = $attr_name_lookup[$raw_k_str] ?? $raw_k_str;
            if (isset($ver_lookup[$raw_k_str . '||' . $raw_v_str])) {
                $disp_v = $ver_lookup[$raw_k_str . '||' . $raw_v_str];
            } elseif (isset($attr_val_lookup[$raw_k_str . '||' . $raw_v_str])) {
                $disp_v = $attr_val_lookup[$raw_k_str . '||' . $raw_v_str];
            } else {
                $disp_v = $raw_v_str;
            }
            $display[$disp_k] = $disp_v;
        }

        return $display;
    }

    /**
     * 获取原始未叠加译文的数据快照与 source_hash（供 AI 批量翻译与人工译文编辑器使用）。
     *
     * @param string $object_type 对象类型：product|category|product_attr|service_tag。
     * @param int    $object_id   对象 ID。
     * @return array<string,mixed>|null
     */
    public function get_source_snapshot($object_type, $object_id) {
        $object_type = $this->normalize_object_type($object_type);
        $object_id = (int) $object_id;
        if ($object_type === '' || $object_id <= 0) {
            return null;
        }

        return $this->without_overlay(function () use ($object_type, $object_id) {
            if ($object_type === 'product') {
                $product = qls_product()->get($object_id, false, true);
                if (!$product) {
                    return null;
                }
                $feature_tags = qls_product()->get_tags($object_id);
                $tag_names = [];
                foreach ((array) $feature_tags as $t) {
                    if (!empty($t->name)) {
                        $tag_names[] = (string) $t->name;
                    }
                }

                $fields = [
                    'title'    => (string) ($product->title ?? ''),
                    'subtitle' => (string) ($product->subtitle ?? ''),
                    'content'  => (string) ($product->content ?? ''),
                    'brand'    => (string) ($product->brand ?? ''),
                    'model'    => (string) ($product->model ?? ''),
                    'params'   => is_array($product->params) ? array_values($product->params) : [],
                    'tags'     => $tag_names,
                ];

                $attributes_raw = [];
                foreach ((array) ($product->attributes ?? []) as $attr) {
                    $vals = [];
                    foreach ((array) ($attr->values ?? []) as $val) {
                        $vals[] = [
                            'id'       => (int) ($val->id ?? 0),
                            'value'    => (string) ($val->value ?? ''),
                            'versions' => array_values(array_map('strval', (array) ($val->versions ?? []))),
                        ];
                    }
                    $attributes_raw[] = [
                        'id'     => (int) ($attr->id ?? 0),
                        'name'   => (string) ($attr->name ?? ''),
                        'values' => $vals,
                    ];
                }

                return [
                    'object_type' => 'product',
                    'object_id'   => $object_id,
                    'slug'        => (string) ($product->slug ?? ''),
                    'label'       => (string) ($product->title ?? ''),
                    'fields'      => $fields,
                    'attributes'  => $attributes_raw,
                    'source_hash' => hash('sha256', (string) wp_json_encode(['fields' => $fields, 'attributes' => $attributes_raw], JSON_UNESCAPED_UNICODE)),
                ];
            }

            if ($object_type === 'product_attr') {
                $product = qls_product()->get($object_id, false, true);
                if (!$product) {
                    return null;
                }
                $attributes_raw = [];
                foreach ((array) ($product->attributes ?? []) as $attr) {
                    $vals = [];
                    foreach ((array) ($attr->values ?? []) as $val) {
                        $vals[] = [
                            'id'       => (int) ($val->id ?? 0),
                            'value'    => (string) ($val->value ?? ''),
                            'versions' => array_values(array_map('strval', (array) ($val->versions ?? []))),
                        ];
                    }
                    $attributes_raw[] = [
                        'id'     => (int) ($attr->id ?? 0),
                        'name'   => (string) ($attr->name ?? ''),
                        'values' => $vals,
                    ];
                }

                return [
                    'object_type' => 'product_attr',
                    'object_id'   => $object_id,
                    'slug'        => (string) ($product->slug ?? ''),
                    'label'       => (string) ($product->title ?? ''),
                    'fields'      => ['attributes' => $attributes_raw],
                    'source_hash' => hash('sha256', (string) wp_json_encode($attributes_raw, JSON_UNESCAPED_UNICODE)),
                ];
            }

            if ($object_type === 'category') {
                $category = qls_category()->get($object_id);
                if (!$category) {
                    return null;
                }
                $fields = [
                    'name'         => (string) ($category->name ?? ''),
                    'description'  => (string) ($category->description ?? ''),
                    'seo_keywords' => (string) ($category->seo_keywords ?? ''),
                ];

                return [
                    'object_type' => 'category',
                    'object_id'   => $object_id,
                    'slug'        => (string) ($category->slug ?? ''),
                    'label'       => (string) ($category->name ?? ''),
                    'fields'      => $fields,
                    'source_hash' => hash('sha256', (string) wp_json_encode($fields, JSON_UNESCAPED_UNICODE)),
                ];
            }

            if ($object_type === 'service_tag') {
                $tag = $this->db->get_by_id('service_tags', $object_id);
                if (!$tag) {
                    return null;
                }
                $fields = [
                    'name' => (string) ($tag->name ?? ''),
                ];

                return [
                    'object_type' => 'service_tag',
                    'object_id'   => $object_id,
                    'slug'        => '',
                    'label'       => (string) ($tag->name ?? ''),
                    'fields'      => $fields,
                    'source_hash' => hash('sha256', (string) wp_json_encode($fields, JSON_UNESCAPED_UNICODE)),
                ];
            }

            return null;
        });
    }

    /**
     * 列出待翻译的商城条目及各语言翻译状态（供 AI 翻译器插件批量加载）。
     *
     * @param string              $object_type 对象类型：product|category|service_tag。
     * @param array<string,mixed> $args        筛选参数：search, category_id, paged, per_page。
     * @return array<string,mixed>
     */
    public function list_source_items($object_type, array $args = []) {
        $object_type = $this->normalize_object_type($object_type);
        if (!in_array($object_type, ['product', 'category', 'service_tag'], true)) {
            $object_type = 'product';
        }

        $paged = max(1, (int) ($args['paged'] ?? 1));
        $per_page = (int) ($args['per_page'] ?? 50);
        if ($per_page === 0) {
            $per_page = 50;
        }
        $limit = $per_page < 0 ? -1 : min(200, max(1, $per_page));
        $offset = $limit > 0 ? ($paged - 1) * $limit : 0;
        $search = sanitize_text_field((string) ($args['search'] ?? ''));
        $category_id = (int) ($args['category_id'] ?? 0);

        $wpdb = $this->db->get_wpdb();
        $items = [];
        $total = 0;

        if ($object_type === 'product') {
            $p_table = $this->db->get_table('products');
            $c_table = $this->db->get_table('categories');
            $where = ['1=1'];
            $params = [];

            if ($category_id > 0) {
                $where[] = 'p.category_id = %d';
                $params[] = $category_id;
            }
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where[] = '(p.title LIKE %s OR p.subtitle LIKE %s OR p.slug LIKE %s)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $where_sql = implode(' AND ', $where);
            $count_sql = "SELECT COUNT(*) FROM {$p_table} p WHERE {$where_sql}";
            $total = (int) $wpdb->get_var(!empty($params) ? $wpdb->prepare($count_sql, $params) : $count_sql);

            $data_sql = "SELECT p.id, p.title, p.slug, p.status, p.updated_at, c.name AS category_name
                         FROM {$p_table} p
                         LEFT JOIN {$c_table} c ON p.category_id = c.id
                         WHERE {$where_sql}
                         ORDER BY p.id DESC";
            $query_params = $params;
            if ($limit > 0) {
                $data_sql .= ' LIMIT %d OFFSET %d';
                $query_params[] = $limit;
                $query_params[] = $offset;
            }
            $rows = $wpdb->get_results(!empty($query_params) ? $wpdb->prepare($data_sql, $query_params) : $data_sql);

            foreach ((array) $rows as $row) {
                $items[] = [
                    'object_type' => 'product',
                    'object_id'   => (int) $row->id,
                    'title'       => (string) $row->title,
                    'slug'        => (string) $row->slug,
                    'meta_label'  => (string) ($row->category_name ?: __('未分类', 'qilingshop')),
                    'status'      => (int) $row->status === 1 ? 'active' : 'draft',
                    'updated_at'  => (string) ($row->updated_at ?? ''),
                    'url'         => $this->get_frontend_url('product', (int) $row->id),
                ];
            }
        } elseif ($object_type === 'category') {
            $c_table = $this->db->get_table('categories');
            $where = ['1=1'];
            $params = [];
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where[] = '(name LIKE %s OR slug LIKE %s)';
                $params[] = $like;
                $params[] = $like;
            }
            $where_sql = implode(' AND ', $where);
            $count_sql = "SELECT COUNT(*) FROM {$c_table} WHERE {$where_sql}";
            $total = (int) $wpdb->get_var(!empty($params) ? $wpdb->prepare($count_sql, $params) : $count_sql);

            $data_sql = "SELECT id, name, slug, status FROM {$c_table} WHERE {$where_sql} ORDER BY sort_order ASC, id DESC";
            $query_params = $params;
            if ($limit > 0) {
                $data_sql .= ' LIMIT %d OFFSET %d';
                $query_params[] = $limit;
                $query_params[] = $offset;
            }
            $rows = $wpdb->get_results(!empty($query_params) ? $wpdb->prepare($data_sql, $query_params) : $data_sql);

            foreach ((array) $rows as $row) {
                $items[] = [
                    'object_type' => 'category',
                    'object_id'   => (int) $row->id,
                    'title'       => (string) $row->name,
                    'slug'        => (string) $row->slug,
                    'meta_label'  => __('商品分类', 'qilingshop'),
                    'status'      => (int) $row->status === 1 ? 'active' : 'draft',
                    'updated_at'  => '',
                    'url'         => $this->get_frontend_url('category', (int) $row->id),
                ];
            }
        } else {
            $s_table = $this->db->get_table('service_tags');
            $where = ['1=1'];
            $params = [];
            if ($search !== '') {
                $like = '%' . $wpdb->esc_like($search) . '%';
                $where[] = 'name LIKE %s';
                $params[] = $like;
            }
            $where_sql = implode(' AND ', $where);
            $count_sql = "SELECT COUNT(*) FROM {$s_table} WHERE {$where_sql}";
            $total = (int) $wpdb->get_var(!empty($params) ? $wpdb->prepare($count_sql, $params) : $count_sql);

            $data_sql = "SELECT id, name, status FROM {$s_table} WHERE {$where_sql} ORDER BY sort_order ASC, id DESC";
            $query_params = $params;
            if ($limit > 0) {
                $data_sql .= ' LIMIT %d OFFSET %d';
                $query_params[] = $limit;
                $query_params[] = $offset;
            }
            $rows = $wpdb->get_results(!empty($query_params) ? $wpdb->prepare($data_sql, $query_params) : $data_sql);

            foreach ((array) $rows as $row) {
                $items[] = [
                    'object_type' => 'service_tag',
                    'object_id'   => (int) $row->id,
                    'title'       => (string) $row->name,
                    'slug'        => '',
                    'meta_label'  => __('服务标签', 'qilingshop'),
                    'status'      => (int) $row->status === 1 ? 'active' : 'draft',
                    'updated_at'  => '',
                    'url'         => '',
                ];
            }
        }

        // 附加各条目已有译文语言映射
        $ids = array_values(array_filter(array_map(static function ($item) {
            return (int) ($item['object_id'] ?? 0);
        }, $items)));

        $translated_map = [];
        if (!empty($ids) && $this->table_exists()) {
            $t_table = $this->db->get_table('translations');
            $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
            $t_sql = "SELECT object_id, lang, status, updated_at FROM {$t_table} WHERE object_type = %s AND object_id IN ({$placeholders})";
            $t_params = array_merge([$object_type], $ids);
            $t_rows = $wpdb->get_results($wpdb->prepare($t_sql, $t_params));
            foreach ((array) $t_rows as $tr) {
                $oid = (int) $tr->object_id;
                $l = $this->normalize_lang((string) $tr->lang);
                if ($l !== '') {
                    $translated_map[$oid][$l] = [
                        'status'     => (string) $tr->status,
                        'updated_at' => (string) $tr->updated_at,
                    ];
                }
            }
        }

        foreach ($items as &$item) {
            $oid = (int) $item['object_id'];
            $item['translations'] = $translated_map[$oid] ?? [];
        }
        unset($item);

        return [
            'object_type' => $object_type,
            'items'       => $items,
            'total'       => $total,
            'paged'       => $paged,
            'per_page'    => $limit,
            'total_pages' => $limit > 0 ? max(1, (int) ceil($total / $limit)) : 1,
        ];
    }

    /**
     * 列出译文表中的已有翻译记录（用于译文管理页查看/检索/删除）。
     *
     * @param array<string,mixed> $args 筛选参数：object_type, lang, status, search, paged, per_page。
     * @return array<string,mixed>
     */
    public function list_translation_records(array $args = []) {
        if (!$this->table_exists()) {
            return ['items' => [], 'total' => 0, 'paged' => 1, 'per_page' => 20, 'total_pages' => 1];
        }

        $object_type = $this->normalize_object_type((string) ($args['object_type'] ?? ''));
        $lang = $this->normalize_lang((string) ($args['lang'] ?? ''));
        $status = sanitize_key((string) ($args['status'] ?? ''));
        $search = sanitize_text_field((string) ($args['search'] ?? ''));
        $paged = max(1, (int) ($args['paged'] ?? 1));
        $per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
        $offset = ($paged - 1) * $per_page;

        $wpdb = $this->db->get_wpdb();
        $t_table = $this->db->get_table('translations');
        $where = ['1=1'];
        $params = [];

        if ($object_type !== '') {
            $where[] = 'object_type = %s';
            $params[] = $object_type;
        }
        if ($lang !== '') {
            $where[] = 'lang = %s';
            $params[] = $lang;
        }
        if (in_array($status, ['published', 'draft'], true)) {
            $where[] = 'status = %s';
            $params[] = $status;
        }
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = 'payload LIKE %s';
            $params[] = $like;
        }

        $where_sql = implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM {$t_table} WHERE {$where_sql}";
        $total = (int) $wpdb->get_var(!empty($params) ? $wpdb->prepare($count_sql, $params) : $count_sql);

        $data_sql = "SELECT id, object_type, object_id, lang, source_hash, payload, status, updated_at
                     FROM {$t_table}
                     WHERE {$where_sql}
                     ORDER BY updated_at DESC, id DESC
                     LIMIT %d OFFSET %d";
        $query_params = array_merge($params, [$per_page, $offset]);
        $rows = $wpdb->get_results($wpdb->prepare($data_sql, $query_params));

        $items = [];
        foreach ((array) $rows as $row) {
            $decoded = $this->decode_row_payload($row);
            if (!$decoded) {
                continue;
            }

            $snapshot = $this->get_source_snapshot($decoded['object_type'], $decoded['object_id']);
            $payload = $decoded['payload'];
            $translated_title = (string) ($payload['title'] ?? $payload['name'] ?? '');
            $is_outdated = $snapshot && !empty($decoded['source_hash']) && !empty($snapshot['source_hash']) && $decoded['source_hash'] !== $snapshot['source_hash'];

            $items[] = [
                'id'               => $decoded['id'],
                'object_type'      => $decoded['object_type'],
                'object_id'        => $decoded['object_id'],
                'lang'             => $decoded['lang'],
                'status'           => $decoded['status'],
                'updated_at'       => $decoded['updated_at'],
                'source_label'     => $snapshot ? (string) ($snapshot['label'] ?? '#' . $decoded['object_id']) : ('#' . $decoded['object_id']),
                'translated_label' => $translated_title !== '' ? $translated_title : __('(规格/属性译文)', 'qilingshop'),
                'is_outdated'      => $is_outdated,
                'url'              => $this->get_frontend_url($decoded['object_type'] === 'product_attr' ? 'product' : $decoded['object_type'], $decoded['object_id'], $decoded['lang']),
            ];
        }

        return [
            'items'       => $items,
            'total'       => $total,
            'paged'       => $paged,
            'per_page'    => $per_page,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ];
    }

    /**
     * 获取指定语言下的商品/分类 Web 前台地址。
     *
     * @param string $object_type 对象类型。
     * @param int    $object_id   对象 ID。
     * @param string $lang        目标语言代码。
     * @return string
     */
    public function get_frontend_url($object_type, $object_id, $lang = '') {
        $object_id = (int) $object_id;
        if ($object_id <= 0) {
            return '';
        }

        $lang = $this->normalize_lang($lang);
        return (string) $this->without_overlay(function () use ($object_type, $object_id, $lang) {
            if ($object_type === 'product' || $object_type === 'product_attr') {
                $product = qls_product()->get($object_id, false, false);
                if (!$product || empty($product->slug)) {
                    return '';
                }
                if ($lang !== '' && function_exists('developer_starter_get_frontend_route_url')) {
                    $url = (string) developer_starter_get_frontend_route_url('qilingshop.product', [
                        'product_slug' => sanitize_title((string) $product->slug),
                    ], $lang);
                    if ($url !== '') {
                        return $url;
                    }
                }
                if (function_exists('qls_shop_public')) {
                    return (string) qls_shop_public()->get_product_url($product);
                }
            } elseif ($object_type === 'category') {
                $category = qls_category()->get($object_id);
                if (!$category || empty($category->slug)) {
                    return '';
                }
                if ($lang !== '' && function_exists('developer_starter_get_frontend_route_url')) {
                    $url = (string) developer_starter_get_frontend_route_url('qilingshop.category', [
                        'category_slug' => sanitize_title((string) $category->slug),
                    ], $lang);
                    if ($url !== '') {
                        return $url;
                    }
                }
                if (function_exists('qls_shop_public')) {
                    return (string) qls_shop_public()->get_category_url($category);
                }
            }

            return '';
        });
    }

    /**
     * 在商城虚拟页输出多语言 hreflang alternate 标签。
     *
     * @param string $object_type 对象类型：product|category。
     * @param int    $object_id   对象 ID。
     * @return void
     */
    public function output_alternate_hreflang_links($object_type, $object_id) {
        if (!$this->is_theme_multilingual_enabled()) {
            return;
        }

        $object_id = (int) $object_id;
        if ($object_id <= 0 || !in_array($object_type, ['product', 'category'], true)) {
            return;
        }

        $languages = $this->get_available_languages();
        if (count($languages) <= 1) {
            return;
        }

        $default_lang = $this->get_default_lang();
        $default_url = '';

        foreach ($languages as $lang_code => $info) {
            $url = $this->get_frontend_url($object_type, $object_id, $lang_code);
            if ($url === '') {
                continue;
            }
            $hreflang = !empty($info['locale'])
                ? str_replace('_', '-', (string) $info['locale'])
                : (string) $lang_code;
            echo '<link rel="alternate" hreflang="' . esc_attr($hreflang) . '" href="' . esc_url($url) . '">' . "\n";

            if ($lang_code === $default_lang) {
                $default_url = $url;
            }
        }

        if ($default_url !== '') {
            echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($default_url) . '">' . "\n";
        }
    }
}

/**
 * 获取商城多语言翻译管理实例。
 *
 * @return QLS_Shop_Translations
 */
function qls_shop_translations() {
    return QLS_Shop_Translations::instance();
}
