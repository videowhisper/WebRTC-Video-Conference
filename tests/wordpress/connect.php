<?php
/** Owned native fixture only; all CRM HTTP is intercepted before any network connection. */
use VWCONF\StreamingConnect\Connection;
wp_set_current_user(1);
$key='vwconf_crm_connection_'.get_current_blog_id().'_1';
$before=get_option($key,null);$manual=get_option('vwconf_settings',[]);$calls=[];$checks=[];$scenario='normal';$provisioned=false;$proofChecks=0;
$check=static function($value,$message)use(&$checks){if(!$value)throw new RuntimeException($message);$checks[]=$message;};
$fail=static function($fn,$message)use($check){try{$fn();}catch(Throwable $error){$check(true,$message);return;}$check(false,$message);};
$token='synthetic-owned-account-token';$session=str_repeat('a',64);
$account=['id'=>7,'name'=>'conference.example.test','token'=>$token];
$form=['form'=>['name'=>'Register','instructions'=>'Fixture instructions','terms'=>'Fixture account terms','termsUrl'=>'https://consult.videowhisper.com/terms/'],'fields'=>[['name'=>'Website','type'=>'url'],['name'=>'Purpose','type'=>'select','options'=>['Testing','Meetings']],'Topics'=>['name'=>'Topics','type'=>'multiselect','options'=>['Media','Support']]]];
$mock=static function($pre,$args,$url)use(&$calls,&$scenario,&$provisioned,&$proofChecks,$account,$form,$token,$session){
 if(!str_starts_with($url,'https://consult.videowhisper.com/wp-json/video-live-support/v1/remote/'))throw new RuntimeException('Unexpected HTTP target');
 $route=basename(wp_parse_url($url,PHP_URL_PATH));$body=json_decode($args['body']??'{}',true);$calls[]=[$route,$args,$body];
 if($scenario==='network')return new WP_Error('synthetic_network','Synthetic fixture failure');
 if($scenario==='redirect')return ['body'=>'{}','response'=>['code'=>302],'headers'=>['location'=>'https://other.example.test/']];
 if($scenario==='changed_form'&&$route==='config')return ['body'=>wp_json_encode(array_replace_recursive($form,['form'=>['terms'=>'CHANGED TERMS']])),'response'=>['code'=>200]];
 if($scenario==='malformed')return ['body'=>'null','response'=>['code'=>200]];
 if($route==='callback-capabilities'){if(in_array($scenario,['old_provider','old_provider_conflict'],true))return ['body'=>'{}','response'=>['code'=>404]];$data=['version'=>1,'atomic'=>true,'site_proof'=>true,'reviewed_replacement'=>true,'named_accounts'=>true,'products'=>['videowhisper-video-conference']];}
 elseif($route==='callback-provision'){
  if($scenario==='provision_fail')return new WP_Error('synthetic_provision','Fixture failure');
  $challenge=array_intersect_key($body,array_flip(['nonce','expires','site','plugin','account_id']));$challenge['version']=1;$challenge['provider']='https://consult.videowhisper.com';$challenge['properties_hash']=hash('sha256',wp_json_encode($body['properties']));if(!empty($body['replace']))$challenge['replacement_hash']=hash('sha256',wp_json_encode($body['expected']));
  $request=new WP_REST_Request('POST','/videowhisper-streaming-connect/v1/proof');$request->set_header('Content-Type','application/json');$request->set_body(wp_json_encode($challenge));
  $reply=Connection::proof($request);if(is_wp_error($reply))throw new RuntimeException('Valid pending proof rejected');
  $text=implode("\n",['vws-streaming-callback-v1',$body['nonce'],$body['expires'],$body['site'],$challenge['provider'],$body['plugin'],$body['account_id'],$challenge['properties_hash']]);
  if(isset($challenge['replacement_hash']))$text.="\n".$challenge['replacement_hash'];
  if($reply->get_data()['proof']!==hash_hmac('sha256',$text,$body['proof_key'])||!str_contains($reply->get_headers()['Cache-Control'],'no-store'))throw new RuntimeException('Site proof signature/cache failure');$proofChecks++;
  foreach(['site'=>'https://foreign.example.org/','provider'=>'https://foreign.example.org','account_id'=>999,'properties_hash'=>str_repeat('0',64),'expires'=>time()-1]as$field=>$wrong){$bad=clone $request;$bad->set_body(wp_json_encode(array_replace($challenge,[$field=>$wrong])));if(!is_wp_error(Connection::proof($bad)))throw new RuntimeException('Proof binding failed: '.$field);$proofChecks++;}
  if(isset($challenge['replacement_hash'])){$bad=clone $request;$bad->set_body(wp_json_encode(array_replace($challenge,['replacement_hash'=>str_repeat('0',64)])));if(!is_wp_error(Connection::proof($bad)))throw new RuntimeException('Proof not bound to reviewed callback digest');$proofChecks++;}
  $provisioned=true;$data=['version'=>1,'account_id'=>$body['account_id'],'nonce'=>$scenario==='wrong_receipt'?'incorrect':$body['nonce'],'configured'=>['loginURL'=>hash('sha256',rest_url('videowhisper-conference/v1/auth'))]];
 }
 elseif($route==='config'){$data=$form;if($scenario==='no_website')array_shift($data['fields']);}
 elseif(in_array($route,['login','register'],true))$data=['contact_id'=>7,'confirmed'=>false];
 elseif($route==='confirm')$data=['confirmed'=>true,'contact_id'=>7,'remote_token'=>$session,'remote_token_expires'=>time()+3600,'contact_pin'=>'DO-NOT-STORE-PERMANENT-PIN','accounts'=>[$account]];
 elseif(in_array($route,['accounts','account_new'],true)){
  $data=['accounts'=>[$account]];
  if($scenario==='organization') {
   $host=wp_parse_url(home_url('/'),PHP_URL_HOST);
   $data=['accounts'=>[
    ['id'=>8,'name'=>'unrelated.example.test','token'=>$token],
    ['id'=>9,'name'=>$host.'-conference','token'=>$token],
    ['id'=>10,'name'=>'linked-by-website','website'=>home_url('/'),'token'=>$token],
    ['id'=>11,'name'=>'verified-by-provider','lifecycle'=>['domain'=>$host],'token'=>$token],
   ],'organization_name'=>'Review organization','organization_plan_name'=>'Review membership','accounts_quota'=>['scope'=>'organization','used'=>5,'remaining'=>2,'can_create'=>true,'new_account_plan_name'=>'Review streaming trial']];
  }
 }
 elseif($route==='settings'){
  $data=['settings'=>['vwsSocket'=>'https://signal.example.test:3000','vwsAccount'=>$account['name'],'vwsToken'=>$token,'arbitrary_private_setting'=>'DO-NOT-IMPORT','loginURL'=>rest_url('videowhisper-conference/v1/auth')],'callback_fingerprints'=>['loginURL'=>hash('sha256',rest_url('videowhisper-conference/v1/auth'))],'account'=>['plan_name'=>$scenario==='refresh_details'?'Refreshed developer plan':'Fixture developer plan','plan'=>['Video Bitrate (kbps)'=>512,'Max Connections'=>8,'Internal secret'=>'must-not-render']]];
  if(in_array($scenario,['conflict','old_provider_conflict','changed_callback'],true)&&!$provisioned){
   unset($data['settings']['loginURL']);$data['callback_hosts']=['loginURL'=>'other.example.test'];
   $data['callback_fingerprints']['loginURL']=hash('sha256',$scenario==='changed_callback'?'https://other.example.test/new':'https://other.example.test/auth?private=example');
  }
  if($scenario==='missing_callback'||(in_array($scenario,['provision','old_provider','provision_fail','stale_settings','wrong_receipt'],true)&&(!$provisioned||$scenario==='stale_settings'))){unset($data['settings']['loginURL']);$data['callback_fingerprints']=[];}
  if($scenario==='bad_socket')$data['settings']['vwsSocket']='https://name:secret@signal.example.test/path?token=private';
  if($scenario==='insecure_socket')$data['settings']['vwsSocket']='ws://signal.example.test:3000';
  if($scenario==='secure_websocket')$data['settings']['vwsSocket']='wss://signal.example.test:3000';
  if($scenario==='wrong_identity')$data['settings']['vwsAccount']='someone_else';
  if($scenario==='wrong_token')$data['settings']['vwsToken']='another-owned-token';
 }
 else throw new RuntimeException('Unexpected operation');
 return ['body'=>wp_json_encode($data),'response'=>['code'=>200],'headers'=>[]];
};
add_filter('pre_http_request',$mock,1,3);
try{
 delete_option($key);delete_transient($key.'_form');
 ob_start();Connection::render();$html=ob_get_clean();
 $check(count($calls)===0,'Opening Connect makes zero CRM calls');
 $check(str_contains($html,'Email a login code')&&!str_contains($html,'Load registration form')&&str_contains($html,'contact=new'),'Existing-contact tab shows only login');
 $_GET['contact']='new';ob_start();Connection::render();$newHtml=ob_get_clean();unset($_GET['contact']);$check(str_contains($newHtml,'Load registration form')&&!str_contains($newHtml,'Email a login code'),'New-contact tab shows only opt-in registration');$check(count($calls)===0,'Contact tab navigation makes zero provider calls');$check(strrpos($newHtml,'Provider terms')>strrpos($newHtml,'</form>'),'Provider terms links follow forms at section bottom');
 $fail(fn()=>Connection::perform('login',['email'=>'fixture@example.test']),'Login requires explicit consent');
 $check(count($calls)===0,'No contact data sent before consent');
 $check(str_contains($html,'Already have a code?')&&str_contains($html,'Connect with this code'),'Existing code form is visible without a pending session');
 $fail(fn()=>Connection::perform('code_login',['email'=>'fixture@example.test','pin'=>'old-code']),'Existing code also requires explicit consent');
 $check(count($calls)===0,'No code sent before consent');
 Connection::perform('code_login',['email'=>'fixture@example.test','pin'=>'old-code','consent'=>'1']);
 $check(count($calls)===1&&$calls[0][0]==='confirm'&&$calls[0][2]['pin']==='old-code','Existing code confirms directly without an email request');
 $check(!str_contains(wp_json_encode(get_option($key)),'old-code'),'Supplied code is never retained');
 Connection::perform('disconnect',[]);$calls=[];
 wp_set_current_user(0);$fail(fn()=>Connection::perform('load',['consent'=>'1']),'Guests cannot initiate CRM actions');wp_set_current_user(1);
 Connection::perform('load',['consent'=>'1']);
 $check($calls[0][0]==='config'&&empty($calls[0][2]),'Registration schema load sends no personal data');
 $_GET['contact']='new';$beforeRender=count($calls);ob_start();Connection::render();$registrationHtml=ob_get_clean();unset($_GET['contact']);$check(str_contains($registrationHtml,'form-table')&&str_contains($registrationHtml,'Register with VideoWhisper')&&!str_contains($registrationHtml,'Email a login code'),'Loaded registration uses its own table-based form');$check(count($calls)===$beforeRender&&strrpos($registrationHtml,'Provider terms')>strrpos($registrationHtml,'</form>'),'Cached registration render has no HTTP and keeps terms footer last');
 $check(substr_count($registrationHtml,'type="checkbox" name="fields[Topics][]"')===2&&!str_contains($registrationHtml,' multiple'),'Each multi-selection answer has an accessible independent checkbox');
 $check($calls[0][1]['redirection']===0&&$calls[0][1]['limit_response_size']===262144,'Requests disable redirects and bound response size');
 foreach([['consent'=>'1','name'=>'Fixture User','email'=>'fixture@example.test'],['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Unknown'=>'injected']],['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Purpose'=>'Forged']]]as$bad)$fail(fn()=>Connection::perform('register',$bad),'Invalid registration terms or fields rejected');
 $fail(fn()=>Connection::perform('register',['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Topics'=>[['nested']]]]),'Nested multiselect input rejected without conversion');
 $scenario='changed_form';$fail(fn()=>Connection::perform('register',['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Purpose'=>'Testing']]),'Changed provider terms require a form reload before registration');$scenario='normal';
 Connection::perform('register',['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Purpose'=>'Testing','Topics'=>['Media']]]);
 $sent=end($calls)[2];$check($sent['fields']['Website']===home_url('/')&&$sent['client_plugin']==='videowhisper-video-conference','Registration binds site and plugin server-side');
 Connection::perform('confirm',['pin'=>'SYNTHETIC-CODE']);$state=get_option($key);
 $check($state['contact_id']===7&&$state['remote_token']===$session,'Confirmed remote session stored server-side');
 $check(!str_contains(wp_json_encode($state),'DO-NOT-STORE')&&!str_contains(wp_json_encode($state),$token),'Permanent PIN and unselected account tokens are not persisted');
 ob_start();Connection::render();$html=ob_get_clean();$check(!str_contains($html,$session)&&!str_contains($html,$token),'No contact or account credential appears in rendered forms');
 $check(str_contains($html,'conference.example.test')&&str_contains($html,'Use this account'),'Owned account list renders names and numeric IDs only');
 $count=count($calls);$fail(fn()=>Connection::perform('create',[]),'Account creation needs separate approval');$check(count($calls)===$count,'Unapproved creation performs no HTTP');
 $fail(fn()=>Connection::perform('create',['create_approved'=>'1']),'No default name without separate approval');
 Connection::perform('create',['create_approved'=>'1','allow_legacy_name'=>'1']);$check(end($calls)[0]==='account_new'&&!isset(end($calls)[2]['proposed_name']),'Explicit default-name fallback preserves legacy capability');
 $domainFilter=static fn($url,$path)=>'https://demo.example.org/'.ltrim($path,'/');add_filter('home_url',$domainFilter,10,2);
 try{ob_start();Connection::render();$named=ob_get_clean();Connection::perform('create',['create_approved'=>'1']);$check(str_contains($named,'video-conference.demo.example.org')&&end($calls)[2]['proposed_name']==='video-conference.demo.example.org','Displayed and submitted names preserve custom subdomains and remove the VideoWhisper prefix');$check(end($calls)[2]['website']==='https://demo.example.org/','Proposed name does not replace the real site URL');}finally{remove_filter('home_url',$domainFilter,10);}
 $fail(fn()=>Connection::perform('import',['account_id'=>'999']),'Unlisted account selection rejected');
 $beforeImport=vwconf_settings();
 foreach(['bad_socket','insecure_socket','wrong_identity','wrong_token']as$bad){$scenario=$bad;$fail(fn()=>Connection::perform('import',['account_id'=>'7']),'Unsafe callback/settings/identity response rejected: '.$bad);$check(vwconf_settings()===$beforeImport,'Failed import retains manual settings: '.$bad);}
 $scenario='normal';update_option('vwconf_settings',array_merge($beforeImport,['retained_fixture'=>'keep']),false);Connection::perform('import',['account_id'=>'7']);
 $settings=vwconf_settings();$check($settings['account']===$account['name']&&$settings['socket']==='https://signal.example.test:3000'&&$settings['token']===$token,'Validated selected streaming credentials imported');
 $check($settings['retained_fixture']==='keep'&&!isset($settings['arbitrary_private_setting'])&&!isset($settings['loginURL']),'Only adapter allowlist imported and unrelated settings retained');
 $check(get_option($key)['callback_required']===[],'Matching callback verified without a remote write');
 ob_start();Connection::render();$summary=ob_get_clean();
 $check(str_contains($summary,'Connected streaming account')&&str_contains($summary,'Fixture developer plan')&&str_contains($summary,'Video bitrate limit (kbps)')&&str_contains($summary,'Switch or create an account'),'Selection displays the account, plan and safe plan limits');
 $check(!str_contains($summary,'Your streaming accounts')&&!str_contains($summary,'must-not-render')&&!str_contains($summary,$token),'Selected account hides picker and sensitive data');
 $scenario='refresh_details';$state=get_option($key);$legacyState=$state;unset($legacyState['selected_id'],$legacyState['account_details']);update_option($key,$legacyState,false);
 Connection::perform('refresh_selected',['account_id'=>'999']);$check(get_option($key)['selected_id']===7&&get_option($key)['account_details']['plan_name']==='Refreshed developer plan'&&vwconf_settings()===$settings,'Refresh migrates legacy selection, fetches latest plan and preserves streaming settings');
 ob_start();Connection::render();$summary=ob_get_clean();$check(str_contains($summary,'Refreshed developer plan')&&str_contains($summary,'Sync streaming settings')&&str_contains($summary,'Review or configure callback'),'Selected account offers distinct detail, settings and callback actions');
 Connection::perform('sync_selected',[]);$check(vwconf_settings()===$settings,'Sync targets the selected account and preserves unrelated settings');

 $scenario='secure_websocket';$count=count($calls);Connection::perform('provision',['account_id'=>'7']);
 $check(vwconf_settings()['socket']==='https://signal.example.test:3000'&&!in_array('callback-provision',array_column(array_slice($calls,$count),0),true),'Secure wss CRM settings import as HTTPS and an already-correct callback needs no write');
 $scenario='missing_callback';Connection::perform('import',['account_id'=>'7']);
 $check(get_option($key)['callback_required']===['loginURL'],'Missing callback produces explicit setup-required state');
 $check(!in_array('push',array_column($calls,0),true),'Connector never overwrites remote properties');
 $beforeProvision=vwconf_settings();
 foreach(['old_provider','provision_fail','stale_settings','wrong_receipt']as$bad){$scenario=$bad;$provisioned=false;$saved=get_option($key);$fail(fn()=>Connection::perform('provision',['account_id'=>'7']),'Safe provisioning rejects incomplete provider transaction: '.$bad);$check(vwconf_settings()===$beforeProvision&&get_option($key)===$saved,'Failed provisioning preserves local settings/session: '.$bad);}
 $scenario='old_provider_conflict';$provisioned=false;$count=count($calls);Connection::perform('provision',['account_id'=>'7']);
 ob_start();Connection::render();$preview=ob_get_clean();
 $check(str_contains($preview,'other.example.test')&&str_contains($preview,'needs an update')&&!str_contains($preview,'Confirm and replace callback'),'Older provider shows review with no write control');
 $scenario='conflict';Connection::perform('provision',['account_id'=>'7']);
 ob_start();Connection::render();$preview=ob_get_clean();
 $review=get_transient($key.'_callback_review');$check(str_contains($preview,'Confirm and replace callback')&&!str_contains($preview,'private=example')&&!str_contains($preview,$token),'Review reveals host and proposed URL only');
 $check(!in_array('callback-provision',array_column(array_slice($calls,$count),0),true)&&vwconf_settings()===$beforeProvision,'Neither preview writes the provider or local settings');
 $fail(fn()=>Connection::perform('confirm_callback',['review_id'=>str_repeat('0',48)]),'Forged review ID rejected');
 $scenario='changed_callback';$count=count($calls);$fail(fn()=>Connection::perform('confirm_callback',['review_id'=>$review['id']]),'Changed callback requires a new review');$check(!in_array('callback-provision',array_column(array_slice($calls,$count),0),true),'Changed precondition stops before write');
 $scenario='conflict';Connection::perform('callback_selected',[]);$review=get_transient($key.'_callback_review');
 Connection::perform('confirm_callback',['review_id'=>$review['id']]);$check($provisioned&&get_option($key)['callback_required']===[],'Approved callback update verifies readback and imports the account');
 $fail(fn()=>Connection::perform('confirm_callback',['review_id'=>$review['id']]),'Confirmed review cannot be replayed');
 $scenario='provision';$provisioned=false;Connection::perform('provision',['account_id'=>'7']);$check($provisioned&&get_option($key)['callback_required']===[],'Site-proven provisioning verifies fresh settings before import');$check($proofChecks>=6,'Proof is signed and bound to site, provider, account, properties and expiry');
 $lastProvision=array_values(array_filter($calls,static fn($row)=>$row[0]==='callback-provision'));$body=end($lastProvision)[2];$check($body['expected']===['loginURL'=>null],'Only an empty callback compare-and-set is requested');
 $proof=new WP_REST_Request('POST','/videowhisper-streaming-connect/v1/proof');$proof->set_header('Content-Type','application/json');$proof->set_body(wp_json_encode(['version'=>1,'nonce'=>$body['nonce']]));$check(is_wp_error(Connection::proof($proof)),'Pending proof removed after completion');
 $count=count($calls);Connection::perform('provision',['account_id'=>'7']);$check(!in_array('callback-provision',array_column(array_slice($calls,$count),0),true),'Already-correct callback imports without another remote write');
 $check(!in_array('push',array_column($calls,0),true),'No unsafe legacy push fallback');
 $_GET['accounts']='1';
 $scenario='organization';Connection::perform('accounts',[]);ob_start();Connection::render();$orgHtml=ob_get_clean();
 $check(strpos($orgHtml,'-conference</strong>')<strpos($orgHtml,'unrelated.example.test</strong>')&&strpos($orgHtml,'linked-by-website</strong>')<strpos($orgHtml,'unrelated.example.test</strong>'),'Domain names and explicit site associations precede other accounts');
 $check((bool) strpos($orgHtml,'verified-by-provider</strong>')&&strpos($orgHtml,'verified-by-provider</strong>')<strpos($orgHtml,'unrelated.example.test</strong>'),'Live CRM lifecycle domain takes priority even with an unrelated name');
 $check(substr_count($orgHtml,'Related to this site')===3,'Only domain-related account rows have a visible label');
 $check(str_contains($orgHtml,'Review organization')&&str_contains($orgHtml,'Review membership')&&str_contains($orgHtml,'Review streaming trial'),'Organization details distinguish the organization plan from the new account plan');
 $check(str_contains($orgHtml,'Shared organization accounts in use: 5. Slots available to you: 2.'),'Provider shared quota is displayed instead of the size of the visible list');
 $check(!str_contains(wp_json_encode(get_option($key)),$token)&&!str_contains($orgHtml,$token),'Account metadata does not persist or display streaming account tokens');
 $scenario='normal';Connection::perform('accounts',[]);ob_start();Connection::render();$oldProvider=ob_get_clean();
 $check(str_contains($oldProvider,'provider has not reported account availability')&&!str_contains($oldProvider,'Review streaming trial'),'Legacy provider fallback drops stale numbers and plan name');

 unset($_GET['accounts']);
 $priorState=get_option($key);$priorSettings=vwconf_settings();
 foreach(['network','redirect','malformed']as$bad){$scenario=$bad;$fail(fn()=>Connection::perform('accounts',[]),'Provider failure rejected: '.$bad);$check(get_option($key)===$priorState&&vwconf_settings()===$priorSettings,'Provider failure retains connection and manual configuration');}
 $scenario='normal';$expired=$priorState;$expired['expires']=time()-1;update_option($key,$expired,false);$count=count($calls);$fail(fn()=>Connection::perform('accounts',[]),'Expired remote session rejected locally');$check(count($calls)===$count,'Expired session causes no HTTP');update_option($key,$priorState,false);
 Connection::perform('disconnect',[]);$check(get_option($key,null)===null&&vwconf_settings()===$priorSettings,'Disconnect removes only the local admin session');
 $scenario='no_website';Connection::perform('load',['consent'=>'1']);Connection::perform('register',['consent'=>'1','terms'=>'1','name'=>'Fixture User','email'=>'fixture@example.test','fields'=>['Purpose'=>'Testing']]);$sent=end($calls)[2];$check(!isset($sent['fields']['Website']),'Provider schema without Website receives no unsolicited field');Connection::perform('disconnect',[]);
 $check(!array_filter($calls,static fn($row)=>!in_array($row[1]['headers']['Referer'],[home_url('/'),'https://demo.example.org/'],true)),'Provider requests identify only the native site URL');
 echo 'Streaming Connect: '.count($checks)." checks passed\n";
}finally{
 remove_filter('pre_http_request',$mock,1);null===$before?delete_option($key):update_option($key,$before,false);update_option('vwconf_settings',$manual,false);delete_transient($key.'_form');wp_set_current_user(1);
}
