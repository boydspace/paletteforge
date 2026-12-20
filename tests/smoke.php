<?php
// Lightweight independent tests. WordPress and YOOtheme are intentionally stubbed.
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS',3600);
define('MINUTE_IN_SECONDS',60);
$options=[]; $cache=[]; $response=[]; $allowed=true; $calls=[];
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
function wp_remote_get($url,$args) {$GLOBALS['calls'][]=$url;return $GLOBALS['response'][$url]??['code'=>403,'body'=>'rate limited'];}
function delete_site_transient($key) {unset($GLOBALS['cache'][$key]);}
function current_user_can($cap) {return $GLOBALS['allowed'] && $cap==='update_plugins';}
class WP_Error {public function __construct(public string $code,public string $message){}}
function is_wp_error($v) {return $v instanceof WP_Error;}
function get_file_data($file,$headers) {return ['version'=>'0.2.2'];}
function download_url($url,$timeout) {$file=tempnam(sys_get_temp_dir(),'pftest');file_put_contents($file,$GLOBALS['zip_bytes']);return $file;}
function wp_delete_file($file) {unlink($file);}
function trailingslashit($path) {return rtrim($path,'/').'/';}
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


// Style management: rename leaves old CSS identifiers working, while only current IDs are offered.
$original=['ysm-marian-blue'=>$style];
$raw=$style; $raw['id']='carnival-purple';
$renamed=Plugin::save_style($original,$raw,'ysm-marian-blue');
expect(isset($renamed['ysm-carnival-purple'])&&!isset($renamed['ysm-marian-blue']),'identifier renamed');
expect(str_contains(Plugin::css($renamed),'.uk-card-ysm-marian-blue')&&str_contains(Plugin::css($renamed),'.uk-card-ysm-carnival-purple'),'rename preserves old and new CSS selectors');
$options[Plugin::OPTION]=$renamed;
$updated=Plugin::extend_type($panel);
expect(($updated['fields']['panel_style']['options']['Card Marian Blue']??null)==='card-ysm-carnival-purple','renamed identifier offered in builder');
expect(!in_array('card-ysm-marian-blue',$updated['fields']['panel_style']['options'],true),'old identifier not offered for new selections');
$raw['id']='ysm-marian-blue';
expect(Plugin::save_style($renamed,$raw)===null,'historical identifier cannot be reused by another style');
$back=Plugin::save_style($renamed,$raw,'ysm-carnival-purple');
expect(isset($back['ysm-marian-blue'])&&in_array('ysm-carnival-purple',$back['ysm-marian-blue']['aliases'],true),'rename back to own alias');
$raw['id']='primary';
expect(Plugin::save_style($renamed,$raw,'ysm-carnival-purple')===null,'native identifier protected');
$raw['id']='bad<script>';
expect(Plugin::save_style($renamed,$raw,'ysm-carnival-purple')===null,'invalid identifier rejected');
$raw['id']='ysm-replacement';
$withReplacement=Plugin::save_style($renamed,$raw);
expect(Plugin::save_style($withReplacement,$raw,'ysm-carnival-purple')===null,'duplicate current identifier rejected');
expect(Plugin::delete_style($withReplacement,'ysm-carnival-purple','')===null,'delete requires explicit choice');
expect(Plugin::delete_style($withReplacement,'default','__remove__')===null,'native style cannot be deleted');
expect(Plugin::delete_style($withReplacement,'ysm-carnival-purple','ysm-carnival-purple')===null,'cannot replace with self');
$partial=$withReplacement; $partial['ysm-replacement']['components']=['card'];
expect(Plugin::delete_style($partial,'ysm-carnival-purple','ysm-replacement')===null,'replacement must cover all components');
$withReplacement['ysm-replacement']['background']='#123456';
$replaced=Plugin::delete_style($withReplacement,'ysm-carnival-purple','ysm-replacement');
expect(!isset($replaced['ysm-carnival-purple'])&&isset($replaced['ysm-replacement']),'deleted palette removed from registry');
expect(str_contains(Plugin::css($replaced),'.uk-card-ysm-marian-blue')&&str_contains(Plugin::css($replaced),'.uk-card-ysm-carnival-purple')&&str_contains(Plugin::css($replaced),'background-color:#123456'),'replacement preserves current and historical selectors');
$deleted=Plugin::delete_style($replaced,'ysm-replacement','__remove__');
expect($deleted===[]&&Plugin::css($deleted)==='','explicit removal clears palette and aliases');
$options[Plugin::OPTION]=$original;

$asset=GitHubUpdater::REPOSITORY.'/releases/download/v0.3.0/'.GitHubUpdater::ASSET;
$hash=str_repeat('a',64);
$release=['tag_name'=>'v0.3.0','draft'=>false,'prerelease'=>false,'body'=>'Release notes','assets'=>[['name'=>GitHubUpdater::ASSET,'browser_download_url'=>$asset,'state'=>'uploaded','digest'=>'sha256:'.$hash]]];
expect(GitHubUpdater::parse_release($release)===['version'=>'0.3.0','package'=>$asset,'url'=>GitHubUpdater::REPOSITORY.'/releases/tag/v0.3.0','hash'=>$hash,'notes'=>'Release notes'],'stable release with checksum parsed');
$bad=$release;$bad['prerelease']=true;
expect(GitHubUpdater::parse_release($bad)===null,'prerelease ignored');
$bad=$release;$bad['assets'][0]['browser_download_url']='https://other.example/bad.zip';
expect(GitHubUpdater::parse_release($bad)===null,'unexpected package host ignored');
$bad=$release;$bad['assets']=[];
expect(GitHubUpdater::parse_release($bad)===null,'missing release ZIP rejected');
$bad=$release;unset($bad['assets'][0]['digest']);
expect(GitHubUpdater::parse_release($bad)===null,'missing checksum rejected');
$bad=$release;unset($bad['draft']);
expect(GitHubUpdater::parse_release($bad)===null,'missing release status rejected');
$repo=['owner'=>['id'=>11556839],'full_name'=>GitHubUpdater::REPO,'private'=>false];
$response=[GitHubUpdater::API=>['code'=>200,'body'=>json_encode($repo)],GitHubUpdater::API.'/releases/latest'=>['code'=>200,'body'=>json_encode($release)]];
$metadata=['UpdateURI'=>GitHubUpdater::REPOSITORY,'Version'=>'0.2.2'];
$file='boydspace-paletteforge/paletteforge.php';
$update=GitHubUpdater::check(false,$metadata,$file);
expect(($update['package']??null)===$asset&&($update['version']??null)==='0.3.0','native update metadata returned');
expect(GitHubUpdater::check(false,$metadata,'other/plugin.php')===false,'unrelated plugin untouched');
expect(count($calls)===2,'cached check does not repeat API requests');
$metadata['Version']='0.3.0';
expect((GitHubUpdater::check(false,$metadata,$file)['package']??null)==='','current release does not offer a download');
expect((GitHubUpdater::check(false,$metadata,$file)['version']??null)==='0.3.0','current release metadata retained for native auto-update toggle');
expect(!isset($update['autoupdate']),'auto-updates not forced');
$plugins=GitHubUpdater::supported([$file=>$metadata,'other/plugin.php'=>[]]);
expect(!empty($plugins[$file]['update-supported'])&&!isset($plugins['other/plugin.php']['update-supported']),'native support advertised only for PaletteForge');
$cache=[GitHubUpdater::CACHE=>[],GitHubUpdater::OLD_CACHE=>[],'update_plugins'=>[]];
$_GET['force-check']='1';$allowed=false;
GitHubUpdater::force_check();
expect(count($cache)===3,'unauthorized forced refresh ignored');
$allowed=true;GitHubUpdater::force_check();
expect($cache===[],'Check Again clears both PaletteForge caches and WordPress update cache');
$metadata['Version']='0.2.2';
expect((GitHubUpdater::check(false,$metadata,$file)['version']??null)==='0.3.0','forced refresh sees newest release immediately');
$cache=[];$response=[];
$fallback=GitHubUpdater::check(false,$metadata,$file);
expect(($fallback['version']??null)==='0.2.2'&&($fallback['package']??null)==='','API failure offers no download but retains native opt-in');
$cache=[];$repo['owner']['id']=999;
$response=[GitHubUpdater::API=>['code'=>200,'body'=>json_encode($repo)],GitHubUpdater::API.'/releases/latest'=>['code'=>200,'body'=>json_encode($release)]];
expect((GitHubUpdater::check(false,$metadata,$file)['package']??null)==='','wrong repository owner rejected');
$repo['owner']['id']=11556839;
$zip_bytes='test archive contents';
$release['assets'][0]['digest']='sha256:'.hash('sha256',$zip_bytes);
$response=[GitHubUpdater::API=>['code'=>200,'body'=>json_encode($repo)],GitHubUpdater::API.'/releases/latest'=>['code'=>200,'body'=>json_encode($release)]];
$context=['plugin'=>$file,'action'=>'update'];
$upgrader=(object)['skin'=>(object)['options'=>[]]];
$download=GitHubUpdater::verify_download(false,$asset,$upgrader,$context);
expect(is_string($download)&&is_file($download)&&($upgrader->skin->options['paletteforge_version']??null)==='0.3.0','verified download accepted');
unlink($download);
$zip_bytes='tampered';
expect(GitHubUpdater::verify_download(false,$asset,$upgrader,$context) instanceof WP_Error,'checksum mismatch blocks update');
expect(GitHubUpdater::verify_download(false,'https://example.org/bad.zip',$upgrader,$context) instanceof WP_Error,'incorrect download URL blocked');
expect(GitHubUpdater::verify_download(false,$asset,$upgrader,['plugin'=>'unrelated/plugin.php'])===false,'unrelated downloads not intercepted');
$wp_filesystem=new class {public function get_contents($path){return " * Version: 0.3.0\n";}};
expect(GitHubUpdater::verify_source('/tmp/boydspace-paletteforge/','',$upgrader,$context)==='/tmp/boydspace-paletteforge/','verified package layout accepted');
expect(GitHubUpdater::verify_source('/tmp/wrong-folder/','',$upgrader,$context) instanceof WP_Error,'incorrect package layout blocked');
echo "All smoke tests passed.\n";
