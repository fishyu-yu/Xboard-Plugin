<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Plugin\RealNameVerify\Support\{Settings,Verification,VerificationException,DiditWebhook,DiditClient};
use Plugin\RealNameVerify\ThirdParty\Didit\Webhooks\CanonicalJson;
(require dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/2026_11_13_000001_create_real_name_verifications.php')->up();
$n=0; function check($test,$message){global $n; ++$n;if(!$test)throw new RuntimeException('FAILED '.$message);}
function fails(callable $f,int $status,string $code=''){try{$f();}catch(VerificationException $e){check($e->httpStatus===$status,'exception HTTP '.$e->httpStatus.' expected '.$status);if($code!=='')check($e->errorCode===$code,'exception code');return;}throw new RuntimeException('Expected failure');}
$workflow='a1111111-1111-4111-8111-111111111111';
$settings=new Settings(['api_key'=>'fictional-key','workflow_id'=>$workflow,'webhook_secret'=>'fictional-secret','panel_url'=>'https://panel.example.test']);
$service=new Verification($settings);$posts=0;$gets=0;$current=[];$mode='Approved';$environment='live';$networkFailure=false;$wrongAssociation=false;$steps=true;$createStatus='Approved';
Http::preventStrayRequests();
Http::fake(function($r) use (&$posts,&$gets,&$current,&$mode,&$environment,&$networkFailure,&$wrongAssociation,&$steps,&$createStatus,$workflow){
 if($r->method()==='POST'){
  ++$posts; check($r->url()==='https://verification.didit.me/v3/session/','fixed POST endpoint');
  check($r['callback']==='https://panel.example.test/real-name-verify'&&$r['callback_method']==='both','trusted callback');
  check(array_keys($r->data())===['workflow_id','vendor_data','callback','callback_method'],'no PII sent');
  $id=sprintf('b1111111-1111-4111-8111-%012d',$posts);$current=['session_id'=>$id,'vendor_data'=>$r['vendor_data'],'workflow_id'=>$workflow];
  return Http::response($current+['status'=>$createStatus,'url'=>'https://verify.didit.me/session/'.$id,'session_token'=>'discard-me'],201);
 }
 ++$gets;check(str_starts_with($r->url(),'https://verification.didit.me/v3/session/')&&str_ends_with($r->url(),'/decision/'),'fixed decision endpoint');
 if($networkFailure)return Http::response(['error'=>'PRIVATE-PROVIDER-BODY'],503);
 $data=$current+['status'=>$mode,'environment'=>$environment,'id_verifications'=>[['status'=>'Approved','document_number'=>'NEVER-STORE']],'liveness_checks'=>[['status'=>'Approved']],'face_matches'=>[['status'=>'Approved']]];
 if($wrongAssociation)$data['vendor_data']=str_repeat('f',64);
 if(!$steps)unset($data['face_matches']);
 return Http::response($data,200);
});
$user=User::create(['email'=>'fixture-private@example.test']);
fails(fn()=>$service->start($user,false),422,'REALNAME_CONSENT_REQUIRED');check($posts===0,'consent before billing');
$s=$service->start($user,true);check(!$s['verified']&&$s['state']==='error'&&!$s['can_start'],'create Approved not trusted');
$row=(array)DB::table(Verification::TABLE)->where('user_id',$user->id)->first();$vendor=$row['vendor_data'];
check(strlen($vendor)===64&&!str_contains($vendor,(string)$user->email),'opaque vendor');
check($row['session_url']!==$s['verification_url']&&str_starts_with(Crypt::decryptString($row['session_url']),'https://verify.didit.me/'),'URL encrypted');
check(!str_contains(json_encode($row),'NEVER-STORE')&&!str_contains(json_encode($row),'discard-me'),'no payload/token stored');
$s=$service->refresh($user,true);check($s['verified']&&$service->isVerified($user),'authoritative real KYC approves');$calls=$gets;
$service->status($user);$service->isVerified($user);$service->assertVerified($user);check($gets===$calls,'GET/access gate local only');
$service->refresh($user);check($gets===$calls,'refresh cooldown');
DB::table(Verification::TABLE)->where('user_id',$user->id)->update(['last_checked_at'=>time()-Verification::APPROVAL_TTL]);
check(!$service->isVerified($user)&&$service->status($user)['state']==='error'&&!$service->status($user)['can_start'],'stale approval blocked without new KYC');
fails(fn()=>$service->assertVerified($user),423,'REALNAME_REQUIRED');$service->refresh($user,true);
$checked=DB::table(Verification::TABLE)->value('last_checked_at');$networkFailure=true;
fails(fn()=>$service->refresh($user,true),503);check(DB::table(Verification::TABLE)->value('last_checked_at')===$checked,'failure not renew confirmation');
check($service->isVerified($user),'cached approval remains valid inside TTL after transient API failure');$calls=$gets;$service->refresh($user);check($gets===$calls,'failed-call cooldown persisted');$networkFailure=false;
$event=['event_id'=>'evt_1','webhook_type'=>'status.updated','timestamp'=>time(),'created_at'=>time(),'environment'=>'live']+$current+['status'=>'Declined','decision'=>['id_verifications'=>[['status'=>'Approved','first_name'=>'PRIVATE-NAME','warnings'=>[]]],'liveness_checks'=>[['status'=>'Approved']],'face_matches'=>[['status'=>'Approved']]]];
$raw=json_encode($event,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$headers=['X-Signature'=>hash_hmac('sha256',$raw,'fictional-secret'),'X-Timestamp'=>(string)$event['timestamp']];
$calls=$gets;$service->handleWebhook($raw,$headers);check($gets===$calls,'webhook does not call slow API');
$row=(array)DB::table(Verification::TABLE)->where('user_id',$user->id)->first();check($row['sync_requested_at']!==null&&$row['last_event_id']==='evt_1'&&(int)$row['last_checked_at']===0,'durable outbox and provisional approval revocation');
check(!$service->isVerified($user),'unconfirmed changed approval denied');$before=$row;$service->handleWebhook($raw,$headers);
check((array)DB::table(Verification::TABLE)->where('user_id',$user->id)->first()===$before,'duplicate event idempotent');
$mode='Declined';$sync=$service->sync(25);check($sync===['processed'=>1,'failed'=>0,'remaining'=>0],'bounded outbox sync');
$row=(array)DB::table(Verification::TABLE)->where('user_id',$user->id)->first();check($row['status']==='Declined'&&$row['verified_at']===null&&$row['sync_requested_at']===null&&$row['next_sync_at']===null,'authority revokes approval and consumes outbox');
$createStatus='Not Started';$s=$service->start($user,true);check($posts===2&&$current['vendor_data']===$vendor&&$s['can_resume'],'retry reuses opaque account id');
$mode='Resubmitted';$service->refresh($user,true);$calls=$posts;$s=$service->start($user,false);check($s['can_resume']&&$posts===$calls,'resubmission resumes without consent/new billing');
$mode='Kyc Expired';$s=$service->refresh($user,true);check($s['can_start']&&!$s['verified']&&$s['state']==='expired','Kyc Expired allows new KYC');
$service->start($user,true);check($posts===3,'third daily attempt');$mode='Expired';$service->refresh($user,true);fails(fn()=>$service->start($user,true),429,'REALNAME_DAILY_LIMIT');
$service->reset($user->id);$row=(array)DB::table(Verification::TABLE)->where('user_id',$user->id)->first();check($row['vendor_data']===$vendor&&(int)$row['attempts']===3&&$row['session_id']===null,'reset retains stable vendor and attempt cap');
$calls=$gets;$service->handleWebhook($raw,$headers);check($gets===$calls&&DB::table(Verification::TABLE)->value('session_id')===null,'old webhook never attaches reset session');
check($service->status($user)['retry_after']>time(),'UTC daily limit retry is Unix timestamp');
DB::table(Verification::TABLE)->where('user_id',$user->id)->update(['attempts_day'=>'2000-01-01']);$service->start($user,true);check(DB::table(Verification::TABLE)->value('attempts')===1,'UTC day count rolls over');
$mode='Approved';$environment='sandbox';$s=$service->refresh($user,true);check(!$s['verified'],'sandbox cannot approve');$environment='live';$steps=false;$s=$service->refresh($user,true);check(!$s['verified'],'missing required KYC step fails closed');$steps=true;
$service->refresh($user,true);$checked=DB::table(Verification::TABLE)->value('last_checked_at');$wrongAssociation=true;fails(fn()=>$service->refresh($user,true),503,'REALNAME_INVALID_RESPONSE');check(DB::table(Verification::TABLE)->value('last_checked_at')===$checked,'mismatch not renew approval');$wrongAssociation=false;
$mode='unknown_PRIVATE_status';$s=$service->refresh($user,true);check(!$s['verified']&&$s['provider_status']===null&&DB::table(Verification::TABLE)->value('status')===null,'unknown status denies without storing raw text');
$adapter=new DiditWebhook($settings);$now=time();$raw='{"event_id":"v2","webhook_type":"data.updated","timestamp":'.$now.',"environment":"live","session_id":"'.$current['session_id'].'","vendor_data":"'.$vendor.'","workflow_id":"'.$workflow.'","empty":{},"list":[],"float":1e-5,"whole":2.0,"unicode":"你好"}';
$canonical=CanonicalJson::canonicalize($raw);check(str_contains($canonical,'"float":1e-05')&&str_contains($canonical,'"whole":2')&&str_contains($canonical,'"empty":{}')&&str_contains($canonical,'"list":[]')&&str_contains($canonical,'你好'),'Python canonical float/object/unicode semantics');
$h=['x-signature-v2-previous'=>[hash_hmac('sha256',$canonical,'fictional-secret')]];check($adapter->verify($raw,$h)['event_id']==='v2','V2 Previous signature accepted');
fails(fn()=>$adapter->verify($raw,['X-Signature-Simple'=>str_repeat('a',64)]),400);
fails(fn()=>$adapter->verify($raw,$h+['X-Timestamp'=>(string)($now-1)]),400);
fails(fn()=>$adapter->verify(str_repeat('x',1048577),[]),413);
$old=str_replace('"timestamp":'.$now,'"timestamp":'.($now-301),$raw);fails(fn()=>$adapter->verify($old,['X-Signature'=>hash_hmac('sha256',$old,'fictional-secret')]),400);
check($adapter->verify($raw,$h+['X-Didit-Test-Webhook'=>'true'])===null,'signed test only ack');
$sandbox=str_replace('"live"','"sandbox"',$raw);check($adapter->verify($sandbox,['X-Signature'=>hash_hmac('sha256',$sandbox,'fictional-secret')])===null,'signed sandbox ignored');
foreach(['http://verify.didit.me/a','https://didit.me.attacker.test/a','https://user@verify.didit.me/a','https://verify.didit.me:444/a','https://evil-didit.me/a','https://didit.me\\@attacker.test'] as $url)check(!DiditClient::isSafeSessionUrl($url),'unsafe provider URL rejected');
check(DiditClient::isSafeSessionUrl('https://verify.didit.me:443/session/abc'),'safe Didit HTTPS URL');
$missing=new Verification(new Settings());check(!$missing->isVerified($user),'missing config fails closed');fails(fn()=>$missing->assertVerified($user),503,'REALNAME_NOT_CONFIGURED');
// Node export filtering uses exactly the same reduced approval rules without N+1 calls.
$mode='Approved';$service->refresh($user,true);$now=time();$records=[];
for($id=2;$id<=1007;++$id){
    $records[]=[
        'user_id'=>$id,'session_id'=>sprintf('e1111111-1111-4111-8111-%012d',$id),
        'vendor_data'=>hash('sha256','fictional-batch-alias-'.$id),'workflow_id'=>$workflow,
        'status'=>'Approved','verified_at'=>$now,'last_checked_at'=>$now,
        'created_at'=>$now,'updated_at'=>$now,
    ];
}
foreach(array_chunk($records,200) as $chunk)DB::table(Verification::TABLE)->insert($chunk);
DB::table(Verification::TABLE)->where('user_id',1003)->update(['last_checked_at'=>$now-Verification::APPROVAL_TTL]);
DB::table(Verification::TABLE)->where('user_id',1004)->update(['status'=>'Declined']);
DB::table(Verification::TABLE)->where('user_id',1005)->update(['workflow_id'=>'f1111111-1111-4111-8111-111111111111']);
DB::table(Verification::TABLE)->where('user_id',1006)->update(['verified_at'=>null]);
DB::table(Verification::TABLE)->where('user_id',1007)->update(['last_checked_at'=>$now+3600]);
DB::enableQueryLog();DB::flushQueryLog();$calls=$gets;
$approved=$service->approvedUserIds([...range(1,1007),'2',-1,'invalid',null,'1008']);$queries=DB::getQueryLog();
check(count($approved)===1002&&count(array_unique($approved))===1002,'batch freshness, workflow, nonapproval and confirmation rules');
check(count($queries)===2&&count($queries[0]['bindings'])<=900&&count($queries[1]['bindings'])<=900,'chunked local batch avoids N+1 and SQLite bind limit');
check($approved===range(1,1002)&&$gets===$calls,'batch returns integer IDs without provider calls');
check($missing->approvedUserIds([1,2])===[]&&$service->approvedUserIds([])===[],'batch empty and missing configuration fail closed');
DB::disableQueryLog();
print 'Domain fake/SQLite checks passed: '.$n."\n";
