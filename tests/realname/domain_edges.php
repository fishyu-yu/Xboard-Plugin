<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugin\RealNameVerify\Support\{Settings,Verification,VerificationException};
realnameMigrate();
$n=0;function check($a,$m){global $n; ++$n;if(!$a)throw new RuntimeException($m);}
$workflow='c1111111-1111-4111-8111-111111111111';$secret='fictional-secret';
$settings=new Settings(['api_key'=>'fictional','workflow_id'=>$workflow,'webhook_secret'=>$secret,'panel_url'=>'https://panel.example.test']);$v=new Verification($settings);
$sessions=[];$creationCalls=0;$gets=[];$failPost=true;$failSession=null;$decision='Approved';
Http::preventStrayRequests();Http::fake(function($r,$options) use(&$sessions,&$creationCalls,&$gets,&$failPost,&$failSession,&$decision,$workflow){
 check(($options['allow_redirects']??null)===false,'no redirects');check(($options['timeout']??null)===15&&($options['connect_timeout']??null)===5,'bounded timeouts');
 if($r->method()==='POST'){
  ++$creationCalls;if($failPost)return Http::response(['error'=>'safe-provider-message-never-forward'],503);
  $id=sprintf('d1111111-1111-4111-8111-%012d',$creationCalls);$sessions[$id]=['session_id'=>$id,'vendor_data'=>$r['vendor_data'],'workflow_id'=>$workflow];
  return Http::response($sessions[$id]+['url'=>'https://didit.me/session/'.$id,'status'=>'In Progress'],201);
 }
 $id=explode('/',$r->url())[5];$gets[]=$id;
 if($id===$failSession)return Http::response(['private'=>'secret'],503);
 return Http::response($sessions[$id]+['status'=>$decision,'environment'=>'live','id_verifications'=>[['status'=>'Approved']],'liveness_checks'=>[['status'=>'Approved']],'face_matches'=>[['status'=>'Approved']]],200);
});
$u=User::create([]);$v->setRequired($u->id,true,'测试要求实名');try{$v->start($u,true);throw new RuntimeException('expected unavailable');}catch(VerificationException $e){check($e->httpStatus===503&&!str_contains($e->getMessage(),'provider'),'safe error');}
$r=(array)DB::table(Verification::TABLE)->where('user_id',$u->id)->first();check((int)$r['attempts']===1&&$r['session_id']===null&&$creationCalls===1,'failed creation counts once without retry');$stable=$r['vendor_data'];$failPost=false;$v->start($u,true);$r=(array)DB::table(Verification::TABLE)->where('user_id',$u->id)->first();check($r['vendor_data']===$stable&&(int)$r['attempts']===2,'retry kept stable account nonce and count');
$v->start($u,true);check($creationCalls===2,'second start never bills existing session');
$u2=User::create([]);$u3=User::create([]);
$v->setRequired($u2->id,true,'测试要求实名');$v->setRequired($u3->id,true,'测试要求实名');
$v->start($u2,true);$v->start($u3,true);
$rows=DB::table(Verification::TABLE)->orderBy('id')->get();check(count(array_unique(array_column($rows->all(),'vendor_data')))===3,'separate random account aliases');
DB::table(Verification::TABLE)->update(['next_sync_at'=>time()-1000]);$failSession=$rows[0]->session_id;
$out=$v->sync(2);check($out===['processed'=>2,'failed'=>1,'remaining'=>1],'bounded fair batch and counters');check(DB::table(Verification::TABLE)->where('user_id',$u->id)->value('last_refresh_attempt_at')>0,'failed sync attempt timestamp committed');
$out=$v->sync(1);check($out===['processed'=>1,'failed'=>0,'remaining'=>0],'bad first row does not starve remaining row');
$r=(array)DB::table(Verification::TABLE)->where('user_id',$u2->id)->first();check((int)$r['next_sync_at']>=time()+43190,'confirmed approval scheduled before TTL');
$decision='Declined';$v->refresh($u2,true);$r=(array)DB::table(Verification::TABLE)->where('user_id',$u2->id)->first();check($r['next_sync_at']===null,'terminal not polled normally');
$event=['event_id'=>'terminal-change','webhook_type'=>'data.updated','timestamp'=>time(),'environment'=>'live','session_id'=>$r['session_id'],'vendor_data'=>$r['vendor_data'],'workflow_id'=>$workflow,'status'=>'Approved'];$raw=json_encode($event);$h=['X-Signature-Previous'=>hash_hmac('sha256',$raw,$secret)];
$v->handleWebhook($raw,$h);check(!$v->isVerified($u2),'claimed payload Approved never grants');$failSession=$r['session_id'];$out=$v->sync();check($out===['processed'=>1,'failed'=>1,'remaining'=>0],'terminal notification retried durably');$r=(array)DB::table(Verification::TABLE)->where('user_id',$u2->id)->first();check($r['sync_requested_at']!==null&&(int)$r['next_sync_at']>time(),'failure retains outbox with backoff');
$v->handleWebhook($raw,$h);check(DB::table(Verification::TABLE)->where('user_id',$u2->id)->value('next_sync_at')===$r['next_sync_at'],'duplicate cannot bypass failure backoff');
$failSession=null;$decision='Approved';$v->refresh($u2,true);$r=(array)DB::table(Verification::TABLE)->where('user_id',$u2->id)->first();check($r['sync_requested_at']===null&&$v->isVerified($u2),'manual refresh consumes durable notification');
$event['event_id']='wrong-vendor';$event['vendor_data']=str_repeat('f',64);$raw=json_encode($event);try{$v->handleWebhook($raw,['X-Signature'=>hash_hmac('sha256',$raw,$secret)]);throw new RuntimeException('expected mismatch');}catch(VerificationException $e){check($e->httpStatus===400,'signed wrong association rejected');}check($v->isVerified($u2),'wrong associated event did not mutate account');
$event['event_id']='non-live';$event['vendor_data']=$r['vendor_data'];$event['environment']='sandbox';$raw=json_encode($event);$v->handleWebhook($raw,['X-Signature'=>hash_hmac('sha256',$raw,$secret)]);check($v->isVerified($u2),'sandbox webhook has no effect');
// A full batch of orphaned records must not starve a surviving account's due notification.
DB::table(Verification::TABLE)->update(['next_sync_at' => null]);
for ($index = 0; $index < 25; ++$index) {
    DB::table(Verification::TABLE)->insert([
        'user_id' => 1000 + $index,
        'session_id' => sprintf('eeeeeeee-1111-4111-8111-%012d', $index),
        'vendor_data' => str_repeat('e', 64), 'workflow_id' => $workflow, 'status' => 'In Progress',
        'next_sync_at' => time() - 10000 + $index, 'created_at' => time(), 'updated_at' => time(),
    ]);
}
DB::table(Verification::TABLE)->where('user_id', $u3->id)->update(['next_sync_at' => time() - 100]);
$getsBefore = count($gets);
$out = $v->sync(25);
check($out === ['processed' => 1, 'failed' => 0, 'remaining' => 0], 'deleted-user rows do not occupy the bounded sync batch');
check(count($gets) === $getsBefore + 1 && $v->isVerified($u3), 'surviving due account is reconciled behind more than a full orphan batch');
$out = $v->sync(25);
check($out === ['processed' => 0, 'failed' => 0, 'remaining' => 0], 'repeated sync and backlog counters both exclude deleted users');
print 'Additional transport/reconciliation checks passed: '.$n."\n";
