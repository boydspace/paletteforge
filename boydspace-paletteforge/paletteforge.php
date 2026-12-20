<?php
/**
 * Plugin Name: PaletteForge for YOOtheme Pro
 * Description: Create reusable, named design palettes for native YOOtheme Pro builder components.
 * Version: 0.2.2
 * Author: Andrew M. Boyd
 * Plugin URI: https://github.com/boydspace/paletteforge
 * Update URI: https://github.com/boydspace/paletteforge
 * Requires PHP: 8.1
 * Requires at least: 6.2
 * License: GPL-2.0-or-later
 */
namespace Boydspace\PaletteForge;

if (!defined('ABSPATH')) { exit; }

require_once __DIR__.'/includes/github-updater.php';

final class Plugin {
    const OPTION = 'paletteforge_registry_v1';
    const PAGE = 'paletteforge';
    const COMPONENTS = ['section'=>'Sections','card'=>'Cards','tile'=>'Tiles','button'=>'Buttons','overlay'=>'Overlays','text'=>'Text and headings','alert'=>'Alerts'];
    const COLORS = ['background'=>'Background','text'=>'Text','heading'=>'Headings','muted'=>'Muted text','link'=>'Links','link_hover'=>'Link hover','border'=>'Border','hover_background'=>'Button hover background','hover_text'=>'Button hover text'];
    const LEGACY_IDS = ['tertiary','quaternary','quinary'];

    public static function boot(): void {
        register_activation_hook(__FILE__, [self::class,'migrate']);
        GitHubUpdater::register(__FILE__);
        add_action('wp_loaded', [self::class,'connect'], 12);
        add_action('wp_head', [self::class,'output_css'], 99);
        add_action('admin_menu', [self::class,'menu']);
        add_action('admin_post_paletteforge_save', [self::class,'save']);
        add_action('admin_post_paletteforge_import', [self::class,'import_legacy']);
        add_action('admin_post_paletteforge_delete', [self::class,'delete']);
        add_action('admin_enqueue_scripts', [self::class,'assets']);
        add_filter('plugin_action_links_'.plugin_basename(__FILE__), static function($links) {
            array_unshift($links, '<a href="'.esc_url(self::url()).'">Settings</a>'); return $links;
        });
    }

    public static function migrate(): void {
        if (get_option(self::OPTION, null) !== null) return;
        $old = get_option('ihm_ystyle_registry_v1', []);
        if (is_array($old) && $old) update_option(self::OPTION, $old, false);
    }

    public static function connect(): void {
        if (class_exists('YOOtheme\\Event', false)) {
            \YOOtheme\Event::on('builder.type', [self::class,'extend_type'], -20);
        }
    }

    public static function registry(): array {
        $value = get_option(self::OPTION, []);
        return is_array($value) ? $value : [];
    }

    private static function legacy_active(): bool { return class_exists('jp_yootheme_teritary', false); }
    private static function effective(): array {
        $styles = self::registry();
        if (self::legacy_active()) foreach (self::LEGACY_IDS as $id) unset($styles[$id]);
        return $styles;
    }

    public static function extend_type(array $type): array {
        if (empty($type['fields']) || !is_array($type['fields'])) return $type;
        $styles = self::effective();
        foreach ($type['fields'] as $name => $field) {
            if (!is_array($field) || !isset($field['options']) || !is_array($field['options'])) continue;
            $options = $field['options'];
            $targets = [];
            foreach (['card','tile','overlay'] as $component) {
                if (in_array($component.'-primary', $options, true)) $targets[$component] = [ucfirst($component).' ', $component.'-'];
            }
            if (in_array('primary', $options, true)) {
                if (($type['name'] ?? '') === 'section' && $name === 'style') $targets['section'] = ['', ''];
                elseif ($name === 'alert_style') $targets['alert'] = ['', ''];
                elseif ($name === 'button_style' || ($name === 'link_style' && isset($options['Button Primary']))) $targets['button'] = [$name === 'link_style' ? 'Button ' : '', ''];
                elseif (preg_match('/(?:^|_)(?:color|colour)$/', $name) && !str_contains($name, 'background')) $targets['text'] = ['', ''];
            }
            foreach ($targets as $component => [$label_prefix,$value_prefix]) {
                foreach ($styles as $id => $style) {
                    if (!in_array($component, $style['components'] ?? [], true)) continue;
                    $value = $value_prefix.$id;
                    if (in_array($value, $options, true)) continue;
                    $label = $label_prefix.$style['name'];
                    if (isset($options[$label])) $label .= ' ('.$id.')';
                    $options[$label] = $value;
                }
            }
            $type['fields'][$name]['options'] = $options;
        }
        return $type;
    }

    private static function color($v): string { return is_string($v) ? (sanitize_hex_color(trim($v)) ?: '') : ''; }
    private static function reserved(string $id): bool {
        return in_array($id,['default','primary','secondary','muted','emphasis','hover','overlay','checked','danger','success','warning','none','text','link','link-muted','link-text','background','light','dark','small','medium','large','xlarge','body','header','footer','title','badge','active','disabled','transparent'],true)
            || preg_match('/^(card|tile|overlay|button|section|text|alert|uk)-/', $id);
    }
    private static function slug($value): string {
        return substr(trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower((string)$value)), '-'), 0, 64);
    }
    private static function normalize(array $input): array {
        $out = ['name'=>sanitize_text_field($input['name'] ?? ''), 'components'=>array_values(array_intersect(array_keys(self::COMPONENTS), (array)($input['components'] ?? [])))];
        foreach (self::COLORS as $key=>$label) $out[$key] = self::color($input[$key] ?? '');
        foreach (['radius','border_width'] as $key) $out[$key] = isset($input[$key]) && $input[$key] !== '' && is_numeric($input[$key]) ? (string)max(0,min(100,(int)$input[$key])) : '';
        $out['shadow'] = in_array($input['shadow'] ?? '', ['','none','small','medium','large'], true) ? ($input['shadow'] ?? '') : '';
        return $out;
    }

    /** Aliases preserve saved YOOtheme class names without rewriting page content. */
    private static function aliases(array $style): array {
        return array_values(array_unique(array_filter((array)($style['aliases'] ?? []), static function($id) {
            return is_string($id) && $id !== '' && self::slug($id) === $id && !self::reserved($id);
        })));
    }

    private static function owner(array $styles, string $id): ?string {
        if (isset($styles[$id])) return $id;
        foreach ($styles as $key=>$style) if (in_array($id,self::aliases($style),true)) return (string)$key;
        return null;
    }

    /** Returns a validated new registry, or null without changing anything. */
    public static function save_style(array $styles, array $raw, string $existing = ''): ?array {
        if ($existing !== '' && !isset($styles[$existing])) return null;
        $style = self::normalize($raw);
        $value = $raw['id'] ?? '';
        if (!is_string($value) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$value) || strlen($value)>64 || self::reserved($value)) return null;
        $id = $value === $existing || str_starts_with($value,'ysm-') ? $value : 'ysm-'.$value;
        if ($id === 'ysm-' || strlen($id)>64 || self::reserved($id) || !$style['name'] || !$style['components']) return null;
        $owner = self::owner($styles,$id);
        if ($owner !== null && $owner !== $existing) return null;
        if ($existing !== '') {
            $aliases = self::aliases($styles[$existing]);
            if ($existing !== $id) $aliases[] = $existing;
            $style['aliases'] = array_values(array_unique(array_diff($aliases,[$id])));
            if ($existing !== $id) unset($styles[$existing]);
        }
        $styles[$id] = $style;
        return $styles;
    }

    /** A replacement must style every component of the removed palette. */
    public static function can_replace(array $styles, string $id, string $replacement): bool {
        return $id !== $replacement && isset($styles[$id],$styles[$replacement])
            && !array_diff($styles[$id]['components'] ?? [],$styles[$replacement]['components'] ?? []);
    }

    public static function delete_style(array $styles, string $id, string $replacement): ?array {
        if (!isset($styles[$id]) || self::reserved($id)) return null;
        if ($replacement !== '__remove__') {
            if (!self::can_replace($styles,$id,$replacement) || (self::legacy_active() && in_array($replacement,self::LEGACY_IDS,true))) return null;
            $styles[$replacement]['aliases'] = array_values(array_unique(array_diff(array_merge(
                self::aliases($styles[$replacement]), self::aliases($styles[$id]), [$id]
            ),[$replacement])));
        }
        unset($styles[$id]);
        return $styles;
    }

    public static function css(array $styles): string {
        // Resolve historical IDs directly to their current style for front-end rendering.
        $expanded = $styles;
        foreach ($styles as $id=>$style) foreach (self::aliases($style) as $alias) {
            if (!isset($expanded[$alias]) && !(self::legacy_active() && in_array($alias,self::LEGACY_IDS,true))) $expanded[$alias] = $style;
        }
        $styles = $expanded;
        $css = '';
        foreach ($styles as $id=>$s) {
            if (!is_string($id) || self::slug($id) !== $id || self::reserved($id)) continue;
            $s = self::normalize($s);
            $surfaces = [];
            foreach (['section','card','tile','overlay','alert'] as $c) if (in_array($c,$s['components'],true)) $surfaces[] = '.uk-'.$c.'-'.$id;
            $button = '.uk-button-'.$id;
            $buttons = in_array('button',$s['components'],true);
            $surface = implode(',', $surfaces);
            $common = '';
            if ($s['background']) $common .= 'background-color:'.$s['background'].';';
            if ($s['text']) $common .= 'color:'.$s['text'].';';
            if ($s['border']) $common .= 'border-color:'.$s['border'].';';
            if ($s['border_width'] !== '') $common .= 'border-style:solid;border-width:'.$s['border_width'].'px;';
            if ($s['radius'] !== '') $common .= 'border-radius:'.$s['radius'].'px;';
            $shadows = ['none'=>'none','small'=>'0 2px 8px rgba(0,0,0,.12)','medium'=>'0 5px 18px rgba(0,0,0,.17)','large'=>'0 10px 30px rgba(0,0,0,.23)'];
            if ($s['shadow'] !== '') $common .= 'box-shadow:'.$shadows[$s['shadow']].';';
            $selectors = array_merge($surfaces,$buttons?[$button]:[]);
            if ($selectors && $common) $css .= implode(',', $selectors).'{'.$common.'}';
            if ($surface) {
                $context = ':is('.$surface.')';
                // Low specificity lets explicit element-level text colors win.
                if ($s['heading'] || $s['text']) $css .= $context.' :where(h1,h2,h3,h4,h5,h6,.uk-card-title,.uk-heading-small,.uk-heading-medium,.uk-heading-large,.uk-heading-xlarge,.uk-heading-2xlarge){color:'.($s['heading'] ?: $s['text']).';}';
                if ($s['muted']) $css .= $context.' .uk-text-muted{color:'.$s['muted'].' !important;}';
                if ($s['link']) $css .= $context.' :where(a:not(.uk-button):not([class*="uk-card-"]):not([class*="uk-tile-"])){color:'.$s['link'].';}';
                if ($s['link_hover']) $css .= $context.' :where(a:not(.uk-button):not([class*="uk-card-"]):not([class*="uk-tile-"])):hover{color:'.$s['link_hover'].';}';
            }
            if ($buttons) {
                $hover = ($s['hover_background']?'background-color:'.$s['hover_background'].';':'').($s['hover_text']?'color:'.$s['hover_text'].';':'');
                if ($hover) $css .= $button.':hover,'.$button.':focus-visible{'.$hover.'}';
            }
            if (in_array('text',$s['components'],true) && $s['text']) $css .= '.uk-text-'.$id.'{color:'.$s['text'].' !important;}';
            $css .= "\n";
        }
        return $css;
    }

    public static function output_css(): void {
        if (!class_exists('YOOtheme\\Event',false)) return;
        $css = self::css(self::effective());
        if ($css !== '') echo '<style id="paletteforge">'.$css.'</style>'; // Generated from validated identifiers, colors and enumerations only.
    }

    private static function url(array $args=[]): string { return add_query_arg(['page'=>self::PAGE]+$args, admin_url('options-general.php')); }
    public static function menu(): void { add_options_page('PaletteForge','PaletteForge','manage_options',self::PAGE,[self::class,'page']); }
    private static function authorize(string $action): void { if (!current_user_can('manage_options')) wp_die('Not authorized.'); check_admin_referer($action); }
    private static function redirect(string $status): void { wp_safe_redirect(self::url(['status'=>$status])); exit; }

    public static function save(): void {
        self::authorize('paletteforge_save');
        $raw = isset($_POST['style']) && is_array($_POST['style']) ? wp_unslash($_POST['style']) : [];
        $existing = isset($_POST['existing']) && is_string($_POST['existing']) ? sanitize_key(wp_unslash($_POST['existing'])) : '';
        $styles = self::save_style(self::registry(),$raw,$existing);
        if ($styles === null) self::redirect('invalid');
        update_option(self::OPTION,$styles,false);
        self::redirect('saved');
    }
    public static function delete(): void {
        self::authorize('paletteforge_delete');
        $id = isset($_POST['id']) && is_string($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
        $replacement = isset($_POST['replacement']) && is_string($_POST['replacement']) ? wp_unslash($_POST['replacement']) : '';
        $styles = self::delete_style(self::registry(),$id,$replacement);
        if (empty($_POST['confirm_delete']) || $styles === null) self::redirect('invalid-delete');
        update_option(self::OPTION,$styles,false);
        self::redirect($replacement==='__remove__'?'deleted':'replaced');
    }
    public static function import_legacy(): void {
        self::authorize('paletteforge_import');
        $old = get_option('jp_yootheme_teritary_options', []);
        if (!is_array($old) || !$old) self::redirect('no-legacy');
        $styles = self::registry();
        foreach (['tertiary'=>'t','quaternary'=>'q','quinary'=>'qn'] as $id=>$p) {
            if (self::owner($styles,$id) !== null) continue;
            $light = ($old[$p.'color_mode'] ?? '') === 'uk-light';
            $styles[$id] = self::normalize(['name'=>ucfirst($id),'components'=>array_keys(self::COMPONENTS), 'background'=>$old[$p.'background'] ?? '', 'text'=>$old[$p.'color'] ?? ($light?'#ffffff':''), 'heading'=>$light?'#ffffff':'', 'border'=>$old[$p.'border'] ?? $old[$p.'backborder'] ?? '', 'hover_background'=>$old[$p.'bcolor'] ?? '', 'hover_text'=>$old[$p.'bncolor'] ?? '']);
        }
        update_option(self::OPTION,$styles,false); self::redirect('imported');
    }

    public static function assets($hook): void {
        if ($hook !== 'settings_page_'.self::PAGE) return;
        wp_enqueue_style('paletteforge-admin', plugins_url('admin.css',__FILE__), [], '0.2.2');
        wp_enqueue_script('paletteforge-admin', plugins_url('admin.js',__FILE__), [], '0.2.2',true);
    }

    public static function page(): void {
        if (!current_user_can('manage_options')) return;
        $styles = self::registry();
        $edit = sanitize_key(wp_unslash($_GET['edit'] ?? ''));
        $copy = sanitize_key(wp_unslash($_GET['copy'] ?? ''));
        $remove = sanitize_key(wp_unslash($_GET['remove'] ?? ''));
        if (!isset($styles[$remove]) || self::reserved($remove)) $remove = '';
        if (!isset($styles[$edit])) $edit = '';
        $s = $edit ? $styles[$edit] : ($styles[$copy] ?? ['name'=>'','components'=>array_keys(self::COMPONENTS),'background'=>'#254a70','text'=>'#ffffff']);
        $s = self::normalize($s); if (!$edit && isset($styles[$copy])) $s['name'] .= ' Copy';
        $status = sanitize_key(wp_unslash($_GET['status'] ?? ''));
        $messages = ['saved'=>'Style saved. Reload the YOOtheme Builder to see your options.','deleted'=>'Style removed. Existing layouts using it may need a replacement.','replaced'=>'Style removed. Existing layout identifiers now use the replacement palette.','invalid-delete'=>'Style not removed. Confirm deletion and select a valid replacement or remove without replacement.','imported'=>'Legacy palettes imported. Review color and CSS settings before switching off the old plugin.','no-legacy'=>'No legacy settings were found.','invalid'=>'Style not saved. Check the unique identifier, name, and at least one component.'];
        ?>
        <div class="wrap paletteforge-admin"><h1>PaletteForge</h1><p>Create named styles for the native page builder. Your existing theme styles are unaffected.</p>
        <?php if (isset($messages[$status])): ?><div class="notice <?php echo str_starts_with($status,'invalid')?'notice-error':'notice-info'; ?>"><p><?php echo esc_html($messages[$status]); ?></p></div><?php endif; ?>
        <?php if (!class_exists('YOOtheme\\Event',false)): ?><div class="notice notice-warning"><p>YOOtheme Pro is not detected. Styles can still be configured, but will not appear in a builder until YOOtheme is active.</p></div><?php endif; ?>
        <?php if (self::legacy_active()): ?><div class="notice notice-warning"><p>JP YOOtheme Tertiary is active. It continues to control Tertiary, Quaternary and Quinary until it is deactivated. Import and verify those styles on staging first.</p></div><?php endif; ?>
        <div class="ysm-layout"><section class="ysm-box"><div class="ysm-top"><h2>Saved styles (<?php echo count($styles); ?>)</h2><a class="button" href="<?php echo esc_url(self::url()); ?>">Add style</a></div>
        <?php if (!$styles): ?><p>No custom styles yet.</p><?php endif; ?>
        <?php foreach ($styles as $id=>$item): $item=self::normalize($item); ?><div class="ysm-row"><span class="ysm-swatch" style="background:<?php echo esc_attr($item['background'] ?: '#ffffff'); ?>;color:<?php echo esc_attr($item['text'] ?: '#222222'); ?>">Aa</span><div><strong><?php echo esc_html($item['name']); ?></strong><br><code><?php echo esc_html($id); ?></code></div><div class="ysm-actions"><a href="<?php echo esc_url(self::url(['edit'=>$id])); ?>">Edit</a> | <a href="<?php echo esc_url(self::url(['copy'=>$id])); ?>">Duplicate</a> | <a class="button-link-delete" href="<?php echo esc_url(self::url(['remove'=>$id])); ?>">Delete</a></div></div><?php endforeach; ?>
        <hr><h3>Legacy migration</h3><p>Import colors and identifiers from JP YOOtheme Tertiary. Existing styles are not overwritten. Custom CSS, RGBA values and full UIkit inverse behavior need manual review.</p><form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"><input type="hidden" name="action" value="paletteforge_import"><?php wp_nonce_field('paletteforge_import'); ?><button class="button">Import legacy styles</button></form></section>
        <?php if ($remove): ?>
        <section class="ysm-box"><h2>Delete <?php echo esc_html($styles[$remove]['name']); ?>?</h2>
        <p>Identifier: <code><?php echo esc_html($remove); ?></code>. Existing layouts may reference this identifier or earlier names. Choose a replacement to retain styling, or explicitly remove it without a replacement. Native theme styles cannot be deleted here.</p>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="ysm-delete">
        <input type="hidden" name="action" value="paletteforge_delete"><input type="hidden" name="id" value="<?php echo esc_attr($remove); ?>"><?php wp_nonce_field('paletteforge_delete'); ?>
        <label class="ysm-field">Replacement palette<select name="replacement" required><option value="">Choose an option</option>
        <?php foreach ($styles as $key=>$item): if (!self::can_replace($styles,$remove,$key) || (self::legacy_active() && in_array($key,self::LEGACY_IDS,true))) continue; ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($item['name'].' ('.$key.')'); ?></option><?php endforeach; ?>
        <option value="__remove__">Remove without replacement (existing layouts may lose styling)</option></select></label>
        <p><label><input type="checkbox" name="confirm_delete" value="1" required> I understand and want to delete this style.</label></p>
        <button class="button button-link-delete" type="submit">Delete style</button> <a class="button" href="<?php echo esc_url(self::url()); ?>">Cancel</a></form></section>
        <?php else: ?>
        <section class="ysm-box"><h2><?php echo $edit?'Edit style':'Create a style'; ?></h2><form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" id="ysm-form"><input type="hidden" name="action" value="paletteforge_save"><input type="hidden" name="existing" value="<?php echo esc_attr($edit); ?>"><?php wp_nonce_field('paletteforge_save'); ?>
        <label class="ysm-field">Style name<input name="style[name]" required maxlength="80" value="<?php echo esc_attr($s['name']); ?>" placeholder="Marian Blue"></label>
        <label class="ysm-field">Unique identifier<input name="style[id]" required maxlength="64" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?php echo esc_attr($edit); ?>" placeholder="marian-blue"></label><p class="description">Editable layout identifier. New or renamed identifiers receive an ysm- prefix unless already present (up to 60 characters without the prefix). Previous identifiers remain CSS aliases so saved layouts keep their styling. Select the current identifier when editing old layouts. Use lowercase letters, numbers and hyphens.</p>
        <h3>Components</h3><div class="ysm-checks"><?php foreach(self::COMPONENTS as $key=>$label): ?><label><input type="checkbox" name="style[components][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key,$s['components'],true)); ?>> <?php echo esc_html($label); ?></label><?php endforeach; ?></div>
        <h3>Colors</h3><div class="ysm-colors"><?php foreach(self::COLORS as $key=>$label): ?><label class="ysm-field"><?php echo esc_html($label); ?><span class="ysm-color"><input type="color" data-target="ysm-<?php echo esc_attr($key); ?>" value="<?php echo esc_attr(strlen($s[$key])===7?$s[$key]:'#000000'); ?>"><input id="ysm-<?php echo esc_attr($key); ?>" name="style[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($s[$key]); ?>" pattern="#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})" placeholder="Inherit"></span></label><?php endforeach; ?></div>
        <h3>Shape and depth</h3><div class="ysm-colors"><label class="ysm-field">Border width (px)<input type="number" min="0" max="100" name="style[border_width]" value="<?php echo esc_attr($s['border_width']); ?>" placeholder="Inherit"></label><label class="ysm-field">Corner radius (px)<input type="number" min="0" max="100" name="style[radius]" value="<?php echo esc_attr($s['radius']); ?>" placeholder="Inherit"></label><label class="ysm-field">Shadow<select name="style[shadow]"><?php foreach([''=>'Inherit','none'=>'None','small'=>'Small','medium'=>'Medium','large'=>'Large'] as $v=>$label): ?><option value="<?php echo esc_attr($v); ?>" <?php selected($s['shadow'],$v); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label></div>
        <h3>Palette preview</h3><div class="ysm-preview" id="ysm-preview"><h2>Sample heading</h2><p>Sample body text in your selected palette.</p><p class="ysm-muted">Muted text</p><a href="#" class="ysm-sample-link">Sample link</a><p><button type="button" class="ysm-sample-button">Sample button</button></p></div><p class="description">Illustrative preview. Actual typography and spacing follow the active YOOtheme theme.</p>
        <?php submit_button($edit?'Save changes':'Create style'); ?></form>
        <?php if ($edit): ?><p><a class="button button-link-delete" href="<?php echo esc_url(self::url(['remove'=>$edit])); ?>">Delete style</a></p><?php endif; ?></section><?php endif; ?></div></div>
        <?php
    }
}

Plugin::boot();
