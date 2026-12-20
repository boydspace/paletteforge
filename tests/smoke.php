<?php
// Lightweight independent tests. WordPress and YOOtheme are intentionally stubbed.
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS',3600);
define('MINUTE_IN_SECONDS',60);
$options=[]; $cache=[]; $response=[];
function add_action(...$args) {}
function add_filter(...$args) {}
function register_activation_hook(...$args) {}
function plugin_basename($file) {return 'boydspace-paletteforge/'.basename($file);}
function get_option($key,$default=false) {return $GLOBALS['options'][$key] ?? $default;}
function update_option($key,$v,$autoload=null) {$GLOBALS['options'][$key]=$v;return true;}
function sanitize_hex_color($v) {return preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD',$v)?$v:null;}
function sanitize_text_field($v) {return is_string($v)?trim(strip_tags($v)):'';}
function get_site_transient($key) {return $GLOBALS['cache'][$key]??false;}
function set_site_transient($key,$v,$ttl) {$GLOBALS['cache'][$key]=$v;}
function wp_safe_remote_get($url,$args) {return $GLOBALS['response'];}
function is_wp_error($v) {return false;}
function wp_remote_retrieve_response_code($v) {return $v['code']??0;}
function wp_remote_retrieve_body($v) {return $v['body']??'';}

require __DIR__.'/../boydspace-paletteforge/paletteforge.php';
use Boydspace\PaletteForge\Plugin;
use Boydspace\PaletteForge\GitHubUpdater;

function expect($ok,$label) {if (!$ok) {fwrite(STDERR,"FAIL: $label\n");exit(1);} echo "PASS: $label\n";}
$style=['name'=>'Marian Blue','components'=>['card','tile','section','text','button','overlay','alert'],'text'=>'#ffffff','background'=>'#234567','heading'=>'#abcdef','hover_text'=>'#000000','hover_background'=>'#eeeeee'];
$options['ihm_ystyle_registry_v1']=['ysm-marian-blue'=>$style];
Plugin::migrate();
expect(isset($options[Plugin::OPTION]['ysm-marian-blue']),'prototype registry copied');
expect(isset($options['ihm_ystyle_registry_v1']),'prototype registry untouched');
$panel=['name'=>'panel','fields'=>['panel_style'=>['options'=>['None'=>'','Card Primary'=>'card-primary','Tile Primary'=>'tile-primary']], 'title_color'=>['options'=>['Primary'=>'primary']], 'title_font_family'=>['options'=>['Primary'=>'primary']], 'link_style'=>['options'=>['Button Primary'=>'primary']]]];
$result=Plugin::extend_type($panel);
expect(($result['fields']['panel_style']['options']['Card Marian Blue']??null)==='card-ysm-marian-blue','card added');
expect(($result['fields']['panel_style']['options']['Tile Marian Blue']??null)==='tile-ysm-marian-blue','tile added');
expect(($result['fields']['title_color']['options']['Marian Blue']??null)==='ysm-marian-blue','heading color added');
expect(!isset($result['fields']['title_font_family']['options']['Marian Blue']),'unrelated font field untouched');
expect(($result['fields']['link_style']['options']['Button Marian Blue']??null)==='ysm-marian-blue','button added');
expect(($result['fields']['panel_style']['options']['Card Primary']??null)==='card-primary','native style preserved');
expect(Plugin::extend_type($result)===$result,'builder extension idempotent');
$css=Plugin::css(Plugin::registry());
expect(str_contains($css,'.uk-card-ysm-marian-blue')&&str_contains($css,'background-color:#234567'),'surface CSS generated');
expect(str_contains($css,'.uk-button-ysm-marian-blue:hover'),'hover CSS generated');
expect(!str_contains(Plugin::css(['bad<script>'=>$style]),'<script>'),'invalid identifier rejected');
$bad=$style; $bad['background']='</style><script>bad</script>';
expect(!str_contains(Plugin::css(['ysm-bad'=>$bad]),'<script>'),'invalid color rejected');

$asset=GitHubUpdater::REPOSITORY.'/releases/download/v0.3.0/'.GitHubUpdater::ASSET;
$release=['tag_name'=>'v0.3.0','draft'=>false,'prerelease'=>false,'assets'=>[['name'=>GitHubUpdater::ASSET,'browser_download_url'=>$asset,'state'=>'uploaded']]];
expect(GitHubUpdater::parse_release($release)===['version'=>'0.3.0','package'=>$asset],'stable release parsed');
$bad=$release;$bad['prerelease']=true;
expect(GitHubUpdater::parse_release($bad)===null,'prerelease ignored');
$bad=$release;$bad['assets'][0]['browser_download_url']='https://other.example/bad.zip';
expect(GitHubUpdater::parse_release($bad)===null,'unexpected package host ignored');
$bad=$release;$bad['assets']=[];
expect(GitHubUpdater::parse_release($bad)===null,'missing release ZIP rejected');
$response=['code'=>200,'body'=>json_encode($release)];
$metadata=['UpdateURI'=>GitHubUpdater::REPOSITORY,'Version'=>'0.2.0'];
$file='boydspace-paletteforge/paletteforge.php';
$update=GitHubUpdater::check(false,$metadata,$file);
expect(($update['package']??null)===$asset&&($update['version']??null)==='0.3.0','native update metadata returned');
expect(GitHubUpdater::check(false,$metadata,'other/plugin.php')===false,'unrelated plugin untouched');
$metadata['Version']='0.3.0';
expect((GitHubUpdater::check(false,$metadata,$file)['version']??null)==='0.3.0','current release metadata retained for native auto-update toggle');
expect(!isset($update['autoupdate']),'auto-updates not forced');
$cache=[];$response=['code'=>403,'body'=>'rate limited'];
expect(GitHubUpdater::check(false,$metadata,$file)===false,'API failure does not offer an update');
echo "All smoke tests passed.\n";
