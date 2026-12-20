<?php
namespace Boydspace\PaletteForge;

if (!defined('ABSPATH')) { exit; }

/** Publishes stable releases through WordPress's native update system. */
final class GitHubUpdater {
    const REPOSITORY = 'https://github.com/boydspace/paletteforge';
    const API = 'https://api.github.com/repos/boydspace/paletteforge/releases/latest';
    const ASSET = 'boydspace-paletteforge.zip';
    const CACHE = 'paletteforge_latest_release_v1';
    private static string $plugin = '';

    public static function register(string $file): void {
        self::$plugin = plugin_basename($file);
        add_filter('update_plugins_github.com', [self::class,'check'], 10, 4);
    }

    public static function check($update, array $plugin_data, string $plugin_file, array $locales = []) {
        if ($plugin_file !== self::$plugin || ($plugin_data['UpdateURI'] ?? '') !== self::REPOSITORY) return $update;
        $release = self::latest();
        // WordPress compares versions and records up-to-date releases in no_update,
        // keeping the native auto-update toggle available even when current.
        if (!$release) return $update;
        return [
            'id' => self::REPOSITORY,
            'slug' => dirname($plugin_file),
            'version' => $release['version'],
            'url' => self::REPOSITORY.'/releases/tag/v'.$release['version'],
            'package' => $release['package'],
            'requires_php' => '8.1',
            'requires' => '6.2',
        ];
    }

    /** Returns only releases whose packaged ZIP is hosted in this repository. */
    public static function parse_release(array $data): ?array {
        if (!isset($data['tag_name'],$data['assets']) || !is_string($data['tag_name']) || !is_array($data['assets']) || !empty($data['draft']) || !empty($data['prerelease'])) return null;
        if (!preg_match('/^v(\d+\.\d+\.\d+)$/D', $data['tag_name'], $m)) return null;
        $expected = self::REPOSITORY.'/releases/download/'.$data['tag_name'].'/'.self::ASSET;
        foreach ($data['assets'] as $asset) {
            if (!is_array($asset) || ($asset['name'] ?? '') !== self::ASSET || ($asset['browser_download_url'] ?? '') !== $expected || ($asset['state'] ?? '') !== 'uploaded') continue;
            return ['version'=>$m[1], 'package'=>$expected];
        }
        return null;
    }

    private static function latest(): ?array {
        $cached = get_site_transient(self::CACHE);
        if (is_array($cached)) return isset($cached['version'],$cached['package']) ? $cached : null;
        $response = wp_safe_remote_get(self::API, [
            'timeout'=>5,
            'redirection'=>0,
            'limit_response_size'=>1024*1024,
            'headers'=>['Accept'=>'application/vnd.github+json', 'X-GitHub-Api-Version'=>'2022-11-28', 'User-Agent'=>'PaletteForge-WordPress-Updater'],
        ]);
        $result = null;
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $data = json_decode(wp_remote_retrieve_body($response),true);
            if (is_array($data)) $result = self::parse_release($data);
        }
        // Cache failures briefly; never replace an installed plugin on API failure.
        set_site_transient(self::CACHE,$result ?? [],$result ? HOUR_IN_SECONDS : 10*MINUTE_IN_SECONDS);
        return $result;
    }
}
