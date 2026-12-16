<?php
/**
 * 外观设置管理界面 —— 移植自 原主题 libs/Settings.php。
 * 保留 useIntro / styleoutput / initCdnSetting 职责与备份恢复能力；
 * mdui 面板换为 Fluent 卡片，保存走 WP 原生 admin-post + nonce。
 */

if (!defined('ABSPATH')) exit;

class HF_Settings_Page
{
    const PAGE_SLUG = 'hf-settings';
    const SAVE_ACTION = 'hf_save_settings';
    const NONCE = 'hf_settings_nonce';

    /** @var HF_Form|null 每请求构建一次 */
    private static $form = null;

    public static function form(): HF_Form
    {
        if (self::$form === null) {
            $form = new HF_Form();
            themeConfig($form);
            self::$form = $form;
            HF_Settings::registerDefaults($form->defaults());
        }
        return self::$form;
    }

    /**
     * 前台默认值注册：schema 默认值按主题版本缓存于 autoload option，
     * 避免每个前台请求都重建 86 个表单元素对象。
     */
    public static function bootstrapDefaults(): void
    {
        $cache = get_option('hf_schema_defaults', null);
        if (is_array($cache) && ($cache['version'] ?? '') === HF_Theme::versionPrefix()) {
            HF_Settings::registerDefaults($cache['defaults']);
            return;
        }
        $form = new HF_Form();
        themeConfig($form);
        $defaults = $form->defaults();
        HF_Settings::registerDefaults($defaults);
        update_option('hf_schema_defaults', array(
            'version' => HF_Theme::versionPrefix(),
            'defaults' => $defaults,
        ), true);
    }

    public static function register(): void
    {
        add_action('admin_menu', function () {
            add_theme_page(
                __('FluentPress 设置', 'fluentpress'),
                __('主题设置', 'fluentpress'),
                'manage_options',
                self::PAGE_SLUG,
                array(__CLASS__, 'renderPage')
            );
        });
        add_action('admin_post_' . self::SAVE_ACTION, array(__CLASS__, 'handleSave'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'));
    }

    public static function enqueue($hook): void
    {
        if ($hook !== 'appearance_page_' . self::PAGE_SLUG) {
            return;
        }
        $base = get_template_directory_uri() . '/assets/';
        wp_enqueue_media();
        wp_enqueue_style('hf-admin', $base . 'css/admin.css', array(), HF_Enqueue::ver('assets/css/admin.css'));
        wp_enqueue_script('hf-admin', $base . 'js/admin.js', array(), HF_Enqueue::ver('assets/js/admin.js'), true);
        wp_localize_script('hf-admin', 'HF_ADMIN', array(
            'i18n' => array(
                /* translators: %d: Number of matching settings. */
                'matches' => __('找到 %d 项设置', 'fluentpress'),
                'chooseMedia' => __('从媒体库选择', 'fluentpress'),
                'clearMedia' => __('恢复默认图片', 'fluentpress'),
                'tooManyImages' => __('最多选择 8 张图片。', 'fluentpress'),
                'unsaved' => __('有未保存的更改', 'fluentpress'),
                'saving' => __('正在处理，请稍候…', 'fluentpress'),
                'motionReduced' => __('当前以静态效果显示。', 'fluentpress'),
                'confirmBackup' => __('备份保存的是当前已生效的设置。未保存的更改将丢失。是否继续？', 'fluentpress'),
                'confirmRestore' => __('从备份恢复将覆盖当前外观设置，确定继续？', 'fluentpress'),
                'confirmDelete' => __('删除现有备份后无法恢复，确定继续？', 'fluentpress'),
            ),
        ));
    }

    /** 显示当前版本与配套插件状态。 */
    public static function useIntro(array $current = array()): string
    {
        $pluginOk = HF_Theme::isPluginActive();
        $palettes = HF_Palette::options();
        $materials = HF_Appearance::materials();
        $motions = HF_Appearance::motions();
        $palette = $current['accent_palette'] ?? 'blue';
        $material = $current['navigation_material'] ?? 'mica';
        $material = is_string($material) && isset($materials[$material]) ? $material : 'mica';
        $motion = $current['motion_setting'] ?? 'auto';
        $motion = is_string($motion) && isset($motions[$motion]) ? $motion : 'auto';
        $quickLinks = array(
            'accent_palette' => array('sun', __('配色', 'fluentpress'), $palettes[$palette] ?? $palettes['blue']),
            'navigation_material' => array('grid', __('材质', 'fluentpress'), $materials[$material]),
            'motion_setting' => array('play', __('动效', 'fluentpress'), $motions[$motion]),
        );

        ob_start();
        ?>
        <header class="hf-settings__heading">
          <div class="hf-settings__intro">
            <div class="hf-settings__identity">
              <span class="hf-settings__mark"><?php echo hf_icon('settings', array('inline' => true)); ?></span>
              <div>
                <p class="hf-settings__version"><?php echo esc_html(sprintf(__('版本 %s', 'fluentpress'), HF_Theme::version)); ?></p>
                <h1 class="hf-settings__h1"><?php esc_html_e('FluentPress 设置', 'fluentpress'); ?></h1>
              </div>
            </div>
            <p class="hf-settings__plugin <?php echo $pluginOk ? 'is-ready' : 'is-missing'; ?>">
              <?php echo hf_icon($pluginOk ? 'check-circle' : 'alert', array('inline' => true)); ?>
              <?php echo $pluginOk ? esc_html__('配套插件已启用', 'fluentpress') : esc_html__('配套插件未启用', 'fluentpress'); ?>
            </p>
            <nav class="hf-settings__quick" aria-label="<?php esc_attr_e('外观快捷入口', 'fluentpress'); ?>">
              <?php foreach ($quickLinks as $name => $link): ?>
                <a href="#hf-field-<?php echo esc_attr($name); ?>" data-hf-field="hf-field-<?php echo esc_attr($name); ?>">
                  <?php echo hf_icon($link[0], array('inline' => true)); ?>
                  <span class="hf-settings__quick-text"><strong><?php echo esc_html($link[1]); ?></strong><span data-hf-quick-value><?php echo esc_html($link[2]); ?></span></span>
                </a>
              <?php endforeach; ?>
            </nav>
          </div>
          <div class="hf-settings__preview" data-hf-preview data-hf-preview-material="<?php echo esc_attr($material); ?>">
            <div class="hf-settings__preview-top">
              <h2><?php esc_html_e('外观预览', 'fluentpress'); ?></h2>
              <div class="hf-settings__preview-modes" role="group" aria-label="<?php esc_attr_e('预览色调', 'fluentpress'); ?>" data-hf-preview-controls hidden>
                <button type="button" data-hf-preview-mode="light" aria-pressed="false" aria-label="<?php esc_attr_e('预览浅色', 'fluentpress'); ?>"><?php echo hf_icon('sun', array('inline' => true)); ?></button>
                <button type="button" data-hf-preview-mode="dark" aria-pressed="false" aria-label="<?php esc_attr_e('预览深色', 'fluentpress'); ?>"><?php echo hf_icon('moon', array('inline' => true)); ?></button>
              </div>
            </div>
            <div class="hf-settings__scene" aria-hidden="true">
              <span class="hf-settings__scene-glow"></span>
              <span class="hf-settings__scene-window">
                <span class="hf-settings__scene-rail"><i></i><i></i><i></i></span>
                <span class="hf-settings__scene-content"><i></i><i></i><i></i></span>
              </span>
              <span class="hf-settings__scene-flyout"><?php echo hf_icon('sun', array('inline' => true)); ?><i></i><i></i></span>
            </div>
            <div class="hf-settings__preview-foot">
              <output data-hf-preview-labels><span data-hf-preview-palette><?php echo esc_html($palettes[$palette] ?? $palettes['blue']); ?></span><span data-hf-preview-material-label><?php echo esc_html($materials[$material]); ?></span></output>
              <button type="button" data-hf-preview-replay aria-label="<?php esc_attr_e('重播预览动效', 'fluentpress'); ?>" hidden><?php echo hf_icon('play', array('inline' => true)); ?></button>
            </div>
          </div>
        </header>
        <?php
        return (string) ob_get_clean();
    }

    public static function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress'));
        }
        $form = self::form();
        $current = HF_Settings::instance()->all();
        $notice = isset($_GET['hf-saved']) && is_string($_GET['hf-saved']) ? sanitize_key(wp_unslash($_GET['hf-saved'])) : '';
        $backedUp = HF_Settings::hasBackup();
        $palette = HF_Palette::current();
        $current['accent_palette'] = $palette;
        $motion = $current['motion_setting'] ?? 'auto';
        $motion = in_array($motion, array('auto', 'subtle', 'off'), true) ? $motion : 'auto';
        $invalidLabels = $notice === 'invalid' ? self::invalidLabels() : array();
        $messages = array(
            'saved' => __('设置已保存。', 'fluentpress'),
            'unchanged' => __('设置没有更改。', 'fluentpress'),
            'backup' => __('主题数据已备份。', 'fluentpress'),
            'restore' => __('已从备份恢复。', 'fluentpress'),
            'delete_backup' => __('备份已删除。', 'fluentpress'),
            'nobackup' => __('没有可恢复的备份。', 'fluentpress'),
            'invalid' => __('设置未保存。请检查输入后重试。', 'fluentpress'),
            'storage_error' => __('未能写入设置。请检查站点数据库后重试。', 'fluentpress'),
        );
        $errorNotice = in_array($notice, array('nobackup', 'invalid', 'storage_error'), true);
        $icons = array(
            'indexsetup' => 'sun', 'accent_palette' => 'sun', 'indexname' => 'home',
            'numberofbigpic' => 'grid', 'commentchoice' => 'comments', 'featuresetup' => 'star',
            'pjaxanimate' => 'refresh', 'publiccdnselcet' => 'globe', 'localresourcesrc' => 'globe',
            'bottomleftinfo' => 'code', 'asidesetting' => 'eye',
        );
        ?>
        <div class="wrap hf-settings hf-settings--app" data-hf-palette="<?php echo esc_attr($palette); ?>" data-hf-admin-motion="<?php echo esc_attr($motion); ?>">
          <?php echo self::useIntro($current); ?>
          <?php if ($notice && isset($messages[$notice])): ?>
            <div id="hf-settings-notice" class="hf-status hf-alert <?php echo $errorNotice ? 'hf-alert--error' : 'hf-alert--success'; ?>" role="<?php echo $errorNotice ? 'alert' : 'status'; ?>" tabindex="-1">
              <?php echo hf_icon($errorNotice ? 'error' : 'check-circle', array('inline' => true)); ?>
              <?php echo esc_html($messages[$notice]); ?>
              <?php if ($invalidLabels): ?>
                <span><?php echo esc_html(implode('、', $invalidLabels)); ?></span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hf-settings__form">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_ACTION); ?>" />
            <?php wp_nonce_field(self::NONCE); ?>
            <div class="hf-settings__layout">
              <aside class="hf-settings__sidebar">
                <div class="hf-settings__catalog">
                <div class="hf-settings__search" data-hf-search-ui hidden>
                  <?php echo hf_icon('search', array('inline' => true)); ?>
                  <label class="screen-reader-text" for="hf-settings-search"><?php esc_html_e('搜索设置', 'fluentpress'); ?></label>
                  <input type="search" class="hf-input" id="hf-settings-search" placeholder="<?php esc_attr_e('搜索设置…', 'fluentpress'); ?>" autocomplete="off" aria-keyshortcuts="/" />
                  <kbd aria-hidden="true">/</kbd>
                  <button type="button" class="hf-btn hf-settings__clear" data-hf-clear-search aria-label="<?php esc_attr_e('清除搜索', 'fluentpress'); ?>" hidden><?php echo hf_icon('close', array('inline' => true)); ?></button>
                </div>
                <p class="hf-status hf-settings__count" role="status" data-hf-search-count></p>
                <nav class="hf-settings__categories" aria-label="<?php esc_attr_e('设置分类', 'fluentpress'); ?>">
                  <?php foreach ($form->groups() as $group): ?>
                    <a class="hf-settings__link" href="#<?php echo esc_attr($group->id); ?>" data-hf-section="<?php echo esc_attr($group->id); ?>">
                      <?php echo hf_icon($icons[substr($group->id, strlen('hf-group-'))] ?? 'settings', array('inline' => true)); ?>
                      <span><?php echo esc_html($group->title); ?></span>
                    </a>
                  <?php endforeach; ?>
                </nav>
                </div>
                <a class="hf-settings__backup-shortcut" href="#hf-settings-backup" data-hf-backup-link>
                  <?php echo hf_icon('archive', array('inline' => true)); ?>
                  <span><strong><?php esc_html_e('备份与恢复', 'fluentpress'); ?></strong><small><?php echo $backedUp ? esc_html__('已有可用备份', 'fluentpress') : esc_html__('尚无备份', 'fluentpress'); ?></small></span>
                  <?php echo hf_icon('chevron-right', array('inline' => true)); ?>
                </a>
              </aside>
              <div class="hf-settings__content">
                <div class="hf-settings__empty" data-hf-no-results hidden>
                  <?php echo hf_icon('search', array('inline' => true)); ?>
                  <p><?php esc_html_e('没有匹配的设置', 'fluentpress'); ?></p>
                  <button type="button" class="hf-btn" data-hf-clear-search><?php esc_html_e('清除搜索', 'fluentpress'); ?></button>
                </div>
                <div class="hf-groups">
                  <?php self::renderFields($form, $current); ?>
                </div>
                <div class="hf-settings__save">
                  <p class="hf-status" role="status" data-hf-save-status></p>
                  <button type="submit" name="hf_op" value="save" class="hf-btn hf-btn--accent">
                    <?php echo hf_icon('check', array('inline' => true)); ?>
                    <?php esc_html_e('保存设置', 'fluentpress'); ?>
                  </button>
                </div>
                <details class="hf-settings__backup" id="hf-settings-backup">
                  <summary><?php esc_html_e('备份与恢复', 'fluentpress'); ?></summary>
                  <div class="hf-settings__backup-body">
                    <p><?php echo $backedUp ? esc_html__('有可用的主题设置备份。', 'fluentpress') : esc_html__('尚无主题设置备份。', 'fluentpress'); ?></p>
                    <div class="hf-settings__backup-actions">
                      <button type="submit" name="hf_op" value="backup" class="hf-btn" formnovalidate><?php esc_html_e('备份已保存的设置', 'fluentpress'); ?></button>
                      <button type="submit" name="hf_op" value="restore" class="hf-btn" data-hf-confirm="restore" formnovalidate<?php disabled(!$backedUp); ?>><?php esc_html_e('从备份恢复', 'fluentpress'); ?></button>
                      <button type="submit" name="hf_op" value="delete_backup" class="hf-btn hf-btn--danger" data-hf-confirm="delete" formnovalidate<?php disabled(!$backedUp); ?>><?php esc_html_e('删除备份', 'fluentpress'); ?></button>
                    </div>
                  </div>
                </details>
              </div>
            </div>
          </form>
        </div>
        <?php
    }

    /** Place appearance controls next to the preview while keeping the form's original section anchors. */
    private static function renderFields(HF_Form $form, array $current): void
    {
        $form->groups();
        $names = array('navigation_material', 'motion_setting', 'accent_palette');
        $promoted = array();
        foreach ($form->elements() as $field) {
            if (in_array($field->name, $names, true)) {
                $promoted[$field->name] = $field;
            }
        }
        foreach ($form->items as $item) {
            if ($item instanceof HF_Form_Element) {
                if ($item->name === 'indexsetup') {
                    foreach ($names as $name) {
                        if (isset($promoted[$name])) {
                            $promoted[$name]->render($current);
                        }
                    }
                } elseif (isset($promoted[$item->name])) {
                    continue;
                }
            }
            $item->render($current);
        }
    }

    public static function invalidLabels(): array
    {
        $key = 'hf_invalid_settings_' . get_current_user_id();
        $names = get_transient($key);
        if (!is_array($names)) {
            return array();
        }
        delete_transient($key);
        $labels = array();
        foreach (self::form()->elements() as $field) {
            if (in_array($field->name, $names, true)) {
                $labels[] = $field->label;
            }
        }
        return $labels;
    }

    public static function handleSave(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('权限不足。', 'fluentpress'));
        }
        check_admin_referer(self::NONCE);

        $op = isset($_POST['hf_op']) && is_string($_POST['hf_op']) ? sanitize_key($_POST['hf_op']) : 'save';
        $redirect = admin_url('themes.php?page=' . self::PAGE_SLUG);

        switch ($op) {
            case 'backup':
                $notice = HF_Settings::backup() ? 'backup' : 'storage_error';
                break;
            case 'restore':
                $notice = !HF_Settings::hasBackup() ? 'nobackup'
                    : (HF_Settings::restore() ? 'restore' : 'storage_error');
                break;
            case 'delete_backup':
                $notice = HF_Settings::deleteBackup() ? 'delete_backup' : 'storage_error';
                break;
            case 'save':
                $submitted = isset($_POST['hf']) && is_array($_POST['hf']) ? wp_unslash($_POST['hf']) : array();
                $current = HF_Settings::stored();
                $invalid = array();
                $fields = self::form()->sanitizeSubmitted($submitted, $invalid, $current);
                $next = HF_Settings::restrictExecutableSettings(array_replace($current, $fields), $current);
                if (array_key_exists('LocalResourceSrc', $fields) && current_user_can('unfiltered_html')) {
                    $next = HF_Settings::approveAssetSource($next);
                }

                if ($invalid) {
                    set_transient('hf_invalid_settings_' . get_current_user_id(), $invalid, MINUTE_IN_SECONDS);
                    $notice = 'invalid';
                } else {
                    $notice = $next === $current ? 'unchanged'
                        : (HF_Settings::persist($next) ? 'saved' : 'storage_error');
                }
                break;
            default:
                $notice = 'invalid';
        }

        wp_safe_redirect(add_query_arg('hf-saved', $notice, $redirect), 303);
        exit;
    }
}
