<?php
namespace Boydspace\PaletteForge;

if (!defined('ABSPATH')) { exit; }

/** Native WordPress updates, using the same verified-release flow as Serviam. */
final class GitHubUpdater {
    const REPO = 'boydspace/paletteforge';
    const REPOSITORY = 'https://github.com/'.self::REPO;
    const API = 'https://api.github.com/repos/'.self::REPO;
    const ASSET = 'boydspace-paletteforge.zip';
    const SLUG = 'boydspace-paletteforge';
    const CACHE = 'paletteforge_latest_release_v2';
    const OLD_CACHE = 'paletteforge_latest_release_v1';
    private static string $plugin = '';
    private static string $file = '';

    public static function register(string $file): void {
        self::$file = $file;
        self::$plugin = plugin_basename($file);
        add_action('load-update-core.php', [self::class,'force_check'], 1);
        add_filter('all_plugins', [self::class,'supported']);
        add_filter('update_plugins_github.com', [self::class,'check'], 10, 4);
        add_filter('plugins_api', [self::class,'info'], 10, 3);
        add_filter('upgrader_pre_download', [self::class,'verify_download'], 99, 4);
        add_filter('upgrader_source_selection', [self::class,'verify_source'], 99, 4);
    }

    public static function force_check(): void {
        if (($_GET['force-check'] ?? '') !== '1' || !current_user_can('update_plugins')) return;
        delete_site_transient(self::CACHE);
        delete_site_transient(self::OLD_CACHE);
        delete_site_transient('update_plugins');
    }

    public static function supported(array $plugins): array {
        if (($plugins[self::$plugin]['UpdateURI'] ?? '') === self::REPOSITORY) {
            $plugins[self::$plugin]['update-supported'] = true;
        }
        return $plugins;
    }

    public static function check($update, array $plugin_data, string $plugin_file, array $locales = []) {
        if ($plugin_file !== self::$plugin || ($plugin_data['UpdateURI'] ?? '') !== self::REPOSITORY) return $update;
        $installed = $plugin_data['Version'] ?? '';
        if (!is_string($installed) || $installed === '') return $update;
        $release = self::latest();
        $base = ['id'=>self::REPOSITORY,'slug'=>dirname($plugin_file),'requires_php'=>'8.1','requires'=>'6.2'];
        // Keep WordPress's native update opt-in available even when no verified release is newer.
        if (!$release || !version_compare($release['version'],$installed,'>')) {
            return $base + ['version'=>$installed,'url'=>self::REPOSITORY,'package'=>''];
        }
        return $base + ['version'=>$release['version'],'url'=>$release['url'],'package'=>$release['package']];
    }

    public static function parse_release(array $data): ?array {
        $tag = $data['tag_name'] ?? null;
        if (!is_string($tag) || !preg_match('/^v(\d+\.\d+\.\d+)$/D',$tag,$m)
            || ($data['draft'] ?? true) !== false || ($data['prerelease'] ?? true) !== false
            || !is_array($data['assets'] ?? null)) return null;
        $expected = self::REPOSITORY.'/releases/download/'.$tag.'/'.self::ASSET;
        foreach ($data['assets'] as $asset) {
            if (!is_array($asset) || ($asset['name'] ?? '') !== self::ASSET || ($asset['browser_download_url'] ?? '') !== $expected
                || ($asset['state'] ?? '') !== 'uploaded' || !is_string($asset['digest'] ?? null)
                || !preg_match('/^sha256:([a-f0-9]{64})$/D',$asset['digest'],$hash)) continue;
            return ['version'=>$m[1],'package'=>$expected,'url'=>self::REPOSITORY.'/releases/tag/'.$tag,
                'hash'=>$hash[1],'notes'=>is_string($data['body'] ?? null)?$data['body']:''];
        }
        return null;
    }

    private static function github(string $path): array {
        // Only fixed public GitHub API endpoints are used; redirects are disabled.
        $response = wp_remote_get(self::API.$path, [
            'timeout'=>5, 'redirection'=>0, 'limit_response_size'=>524288,
            'user-agent'=>'PaletteForge-WordPress-Updater',
            'headers'=>['Accept'=>'application/vnd.github+json'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) return [];
        $data = json_decode(wp_remote_retrieve_body($response),true);
        return is_array($data) ? $data : [];
    }

    private static function latest(bool $refresh = false): ?array {
        $cached = get_site_transient(self::CACHE);
        if (!$refresh && is_array($cached)) return isset($cached['version'],$cached['package'],$cached['hash'],$cached['url']) ? $cached : null;
        $repo = self::github('');
        $result = null;
        if (($repo['owner']['id'] ?? 0) === 11556839 && ($repo['full_name'] ?? '') === self::REPO && ($repo['private'] ?? true) === false) {
            $result = self::parse_release(self::github('/releases/latest'));
        }
        set_site_transient(self::CACHE,$result ?? [],$result ? HOUR_IN_SECONDS : 10*MINUTE_IN_SECONDS);
        return $result;
    }

    public static function info($result, $action, $args) {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== dirname(self::$plugin)) return $result;
        $release = self::latest();
        if (!$release) return new \WP_Error('paletteforge_release','No verified PaletteForge release is available.');
        return (object)['name'=>'PaletteForge for YOOtheme Pro','slug'=>dirname(self::$plugin),
            'version'=>$release['version'],'homepage'=>self::REPOSITORY,'download_link'=>$release['package'],
            'requires'=>'6.2','requires_php'=>'8.1','sections'=>[
                'description'=>'Create reusable named design palettes for native YOOtheme Pro builder components.',
                'changelog'=>nl2br(esc_html($release['notes'])),
            ]];
    }

    public static function verify_download($reply,$url,$upgrader,$context) {
        if (($context['plugin'] ?? '') !== self::$plugin || ($context['action'] ?? 'update') !== 'update' || is_wp_error($reply)) return $reply;
        $release = self::latest(true);
        $installed = get_file_data(self::$file,['version'=>'Version']);
        if (!$release || $url !== $release['package'] || !version_compare($release['version'],$installed['version'] ?? '','>'))
            return new \WP_Error('paletteforge_source','PaletteForge release changed or could not be verified. Check for updates again.');
        $file = download_url($url,90);
        if (is_wp_error($file)) return $file;
        $hash = hash_file('sha256',$file);
        if (!is_string($hash) || !hash_equals($release['hash'],$hash)) {
            wp_delete_file($file);
            return new \WP_Error('paletteforge_checksum','PaletteForge ZIP verification failed. Update stopped.');
        }
        $upgrader->skin->options['paletteforge_version'] = $release['version'];
        return $file;
    }

    public static function verify_source($source,$remote,$upgrader,$context) {
        if (is_wp_error($source) || ($context['plugin'] ?? '') !== self::$plugin || ($context['action'] ?? 'update') !== 'update') return $source;
        global $wp_filesystem;
        $contents = $wp_filesystem->get_contents(trailingslashit($source).'paletteforge.php');
        if (basename($source) !== self::SLUG || !$contents || !preg_match('/^\s*\*\s*Version:\s*(\d+\.\d+\.\d+)\s*$/m',$contents,$version)
            || $version[1] !== ($upgrader->skin->options['paletteforge_version'] ?? null))
            return new \WP_Error('paletteforge_layout','The PaletteForge package folder or version is incorrect.');
        return $source;
    }
}
