<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AdminBundle
{
    // xboard-admin-dist ef5f43da. Only patch the exact module whose React bindings were checked.
    public const ENTRY = '/assets/admin/assets/index-CEIYH7i8.js';
    public const ROUTE = '/snell-manager/admin/ef5f43da-120';
    private const DIGEST = 'f04f09a95bfdb04fa5132e336bf87c364d4e360cb95774872ff18eb69e9bcd77';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!$request->isMethod('GET') || !$response->isOk() || $response->headers->has('Content-Encoding')
            || !str_contains((string) $response->headers->get('Content-Type'), 'text/html')) return $response;
        $path = admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', (string) config('app.key'))));
        if (trim($request->path(), '/') !== trim((string) $path, '/')) return $response;
        $html = $response->getContent();
        $src = 'src="' . self::ENTRY . '"';
        if (!is_string($html) || substr_count($html, $src) !== 1 || self::module() === null) return $response;
        $response->setContent(str_replace($src, 'src="' . self::ROUTE . '"', $html));
        foreach (['Content-Length', 'ETag', 'Last-Modified'] as $key) $response->headers->remove($key);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    public function script(): Response
    {
        $js = self::module();
        return new Response($js ?? 'import "' . self::ENTRY . '";', 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private static function module(): ?string
    {
        $path = public_path(ltrim(self::ENTRY, '/'));
        if (!is_readable($path) || filesize($path) > 7000000) return null;
        $source = file_get_contents($path);
        return is_string($source) ? self::adapt($source) : null;
    }

    public static function adapt(string $source): ?string
    {
        if (hash('sha256', $source) !== self::DIGEST) return null;
        $settings = <<<'JS'
Q.jsxs("div",{className:"space-y-3 rounded-lg border bg-muted/20 p-4 font-mono text-xs",children:[
 Q.jsxs("div",{className:"flex items-center justify-between",children:[Q.jsx("strong",{children:"Snell v6 · default"}),Q.jsx("span",{className:"text-muted-foreground",children:"PSK = UUID"})]}),
 ...[["enabled","启用用户同步"],["show","在订阅中显示"]].map(([key,title])=>Q.jsxs("label",{className:"flex items-center justify-between",children:[title,Q.jsx(oZt,{"aria-label":title,checked:x.watch(key)??false,disabled:key==="show"&&!x.watch("enabled"),onCheckedChange:v=>{x.setValue(key,v);if(key==="enabled"&&!v)x.setValue("show",false)}})]},key)),
 Q.jsx("p",{className:"text-muted-foreground",children:"使用 xboard-snell v2 独立部署。隐藏不撤销授权；停用后请等待节点同步。"}),
 Q.jsxs("div",{className:"space-y-3 border-t pt-3",children:[
  Q.jsxs("label",{className:"flex items-center justify-between",children:["启用 ShadowTLS",Q.jsx(oZt,{"aria-label":"启用 ShadowTLS",checked:w?.shadow_tls_enabled??false,onCheckedChange:v=>x.setValue("protocol_settings.shadow_tls_enabled",v)})]}),
  Q.jsx("p",{className:"text-muted-foreground",children:"开关只影响订阅下发。请先按 README 在节点机部署 shadow-tls v3；连接端口填公网端口（如 443），服务端口填本机 Snell 端口（如 6160）。"}),
  w?.shadow_tls_enabled&&Q.jsxs(Q.Fragment,{children:[
   Q.jsxs("label",{className:"block space-y-1",children:["握手域名 (SNI)",Q.jsx(u8e,{className:"h-9 font-mono text-xs",placeholder:"captive.apple.com",autoComplete:"off",spellCheck:false,value:w.shadow_tls_sni??"",onChange:e=>x.setValue("protocol_settings.shadow_tls_sni",e.target.value)})]}),
   Q.jsxs("div",{className:"flex items-end gap-2",children:[
    Q.jsxs("label",{className:"min-w-0 flex-1 space-y-1",children:["ShadowTLS 密码",Q.jsx(u8e,{type:"password",className:"h-9 font-mono text-xs",autoComplete:"new-password",placeholder:w.has_password?"留空保留原密码，填写新值即轮换":"16–64 位，A–Z a–z 0–9 _ -",value:w.shadow_tls_password??"",onChange:e=>x.setValue("protocol_settings.shadow_tls_password",e.target.value)})]}),
    Q.jsx(Lf,{type:"button",variant:"outline",size:"sm",className:"h-9 font-mono text-xs",onClick:async e=>{
     const button=e.currentTarget,previous=x.getValues("protocol_settings.shadow_tls_password");button.disabled=true;
     try{const {data}=await RL(UL+"/plugin/snell-manager/nodes/generate-password",{});
      if(button.isConnected&&previous===x.getValues("protocol_settings.shadow_tls_password"))x.setValue("protocol_settings.shadow_tls_password",data)
     }catch{}finally{button.disabled=false}
    },children:"随机生成"})]}),
   Q.jsxs("div",{className:"flex items-center justify-between gap-2 text-muted-foreground",children:["节点共享；请在保存前复制新密码，保存后不可查看。",
    Q.jsx(Lf,{type:"button",variant:"ghost",size:"sm",disabled:!w.shadow_tls_password,onClick:()=>IS(w.shadow_tls_password).then(ok=>ok?gE.success("已复制新密码"):gE.error("复制失败，请手动复制")),children:"复制新密码"})]})
  ]})]})]})
JS;
        $edits = [
            'e.AnyTLS="anytls",e))(iqt' => 'e.AnyTLS="anytls",e.Snell="snell",e))(iqt',
            '{type:"anytls",label:"AnyTLS"}],sqt=' => '{type:"anytls",label:"AnyTLS"},{type:"snell",label:"Snell"}],sqt=',
            'anytls:"#7E57C2"' => 'anytls:"#7E57C2",snell:"#0D9488"',
            'sqt[iqt.Mieru]}]' => 'sqt[iqt.Mieru]},{value:"snell",label:"Snell",color:sqt.snell}]',
            'enableColumnFilter:!1,size:100},{id:"traffic"' => 'enableColumnFilter:!0,filterFn:(row,key,values)=>values.includes(row.getValue(key)),size:100},{id:"traffic"',
            'Q.jsxs(yzt,{value:l||"",onValueChange:e=>{' => 'Q.jsxs(yzt,{value:l||"",disabled:o?.type==="snell",onValueChange:e=>{',
            'D=()=>{s(!1),a(null),x.reset(i)}' => 'D=()=>{C.current.delete("snell"),s(!1),a(null),x.reset(i)}',
            'rqt.map(({type:e,label:t})' => 'rqt.filter(v=>!o||o.type==="snell"||v.type!=="snell").map(({type:e,label:t})',
            'r&&(l?Q.jsx(o5t' => 'r&&(l==="snell"?' . $settings . ':l?Q.jsx(o5t',
            'r&&l&&Q.jsx(l5t' => 'r&&l&&l!=="snell"&&Q.jsx(l5t',
            'Q.jsx($y,{control:x.control,name:"parent_id"' => 'l!=="snell"&&Q.jsx($y,{control:x.control,name:"parent_id"',
            'Q.jsx($y,{control:x.control,name:"route_ids"' => 'l!=="snell"&&Q.jsx($y,{control:x.control,name:"route_ids"',
            'Q.jsx($y,{control:x.control,name:"machine_id"' => 'l!=="snell"&&Q.jsx($y,{control:x.control,name:"machine_id"',
            'e("form.code.label"),Q.jsxs("span",{className:"ml-1 text-[9px]",children:["(",e("form.code.optional"),")"]})' => 'l==="snell"?"自定义 ID 后缀":e("form.code.label"),Q.jsx("span",{className:"ml-1 text-[9px]",children:e("form.code.optional")})',
            'const n=e.id,i=e.code;return Q.jsxs(Yot' => 'const n=e.id,i=e.type==="snell"?null:e.code;return Q.jsxs(Yot',
            'children:i??n}),e.parent?' => 'children:e.type==="snell"?"Snell · "+n+(e.protocol_settings?.shadow_tls_enabled?" · ShadowTLS":""):i??n}),e.parent?',
            'onClick:()=>{s(e.type),r(e),i(!0)}' => <<<'JS'
onClick:async()=>{
 let node=e;
 if(e.type==="snell"){
  try{const {data}=await IL(UL+"/plugin/snell-manager/nodes/shadow-tls",{params:{id:e.id}});
   if(typeof data?.shadow_tls_enabled!=="boolean")return gE.error("无法读取 ShadowTLS 配置，请刷新重试");
   node={...e,protocol_settings:data}
  }catch{return}
 }
 s(node.type),r(node),i(!0)
}
JS,
            'x.reset({...i,...o,transfer_enable_gb:n' => 'x.reset({...i,...o,...(o.type==="snell"?{code:(o.code??"").replace(/^snell-manager-/,"")} :{}),transfer_enable_gb:n',
            '(await qL({...s,type:l,transfer_enable:i})).data' => <<<'JS'
(await qL({...s,type:l,transfer_enable:i,...(l==="snell"?{
 protocol_settings:{version:6,mode:"default",shadow_tls_enabled:s.protocol_settings?.shadow_tls_enabled??false,
  ...(s.protocol_settings?.shadow_tls_enabled?{shadow_tls_sni:s.protocol_settings.shadow_tls_sni??"",shadow_tls_password:s.protocol_settings.shadow_tls_password??""}:{})},
 machine_id:null,parent_id:null,route_ids:[],enabled:s.enabled??false}: {})})).data
JS,
            'function Zlt(e){return e.filter(e=>e.is_installed' => 'function Zlt(e){return e.filter(e=>e.code!=="snell_manager"&&e.is_installed',
        ];
        foreach ($edits as $anchor => $replacement) {
            if (substr_count($source, $anchor) !== 1) return null;
        }
        // Worker URLs and dynamically resolved assets must still be relative to the original module.
        $edits['import.meta.url'] = '(new URL("' . self::ENTRY . '",location.origin).href)';
        return strtr($source, $edits);
    }
}
