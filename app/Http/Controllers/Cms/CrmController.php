<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Admin CRMs (designs in "desing new"), each served as it is inside the admin page; the CRM menu is in the
// admin sidebar (Growth CRM, Marketing CRM). Their data is saved in the database (crm_states, one row per CRM)
// instead of one browser:
// - Growth CRM has its own "server mode" (/api/session, /api/state); a small bridge sends those calls here.
// - Marketing CRM keeps its data in browser storage; that storage key is answered from the database here.
class CrmController extends Controller
{
    const MAX_BYTES = 8 * 1024 * 1024;

    const CRMS = [
        'growth' => ['file' => 'crm/growth-crm.html', 'title' => 'Growth CRM', 'menu' => 'crmMenu', 'page' => 'erp.crm', 'app' => 'erp.crm.app', 'erpPage' => 'crm', 'home' => 'dashboard', 'dim' => '#101b39a6'],
        'marketing' => ['file' => 'crm/marketing-crm.html', 'title' => 'Marketing CRM', 'menu' => 'mcrmMenu', 'page' => 'erp.marketingCrm', 'app' => 'erp.marketingCrm.app', 'erpPage' => 'marketing-crm', 'home' => 'dashboard', 'dim' => '#09192ac7'],
    ];

    // Admin pages: admin sidebar + the CRM in the content area
    public function page(){
        return $this->shell('growth');
    }

    public function marketingPage(){
        return $this->shell('marketing');
    }

    private function shell($name){
        $crm = self::CRMS[$name];
        return view('cms.crm.index', ['erpPage' => $crm['erpPage'], 'pageTitle' => $crm['title'], 'crm' => $crm + ['appUrl' => route($crm['app'], ['v' => $this->version($name)])]]);
    }

    // Growth CRM itself (shown in the admin page's frame)
    public function app(){
        $html = $this->design('growth');

        // In the admin page the CRM menu is in the admin sidebar, so the CRM's own sidebar is not shown;
        // table cells and their buttons stay on one line (the table scrolls sideways in its card when it is wider)
        $embed = '<style>.side{display:none!important}.main{margin-left:0!important}.hamburger{display:none!important}'
            .'.data td{white-space:nowrap}.action-row{flex-wrap:nowrap}'
            // tables: same style, smaller text and spacing so a row fits the card without sideways scrolling
            .'.data th{padding:10px 7px;font-size:9px;letter-spacing:.6px}.data td{padding:9px 7px;font-size:11px}.data td small{font-size:10px;margin-top:2px}.data .tag{padding:4px 7px;font-size:9.5px}.data .btn.small,.data .action-row .btn{padding:6px 8px;font-size:10px}.action-row{gap:4px}'
            // a table that still does not fit (narrow screen): names and long text may take a second line, tags and buttons never break
            .'.tablewrap.crm-fit .data{min-width:0}.tablewrap.crm-fit .data th{white-space:normal}.tablewrap.crm-fit .data td{white-space:normal;overflow-wrap:anywhere}.tablewrap.crm-fit .data td .tag,.tablewrap.crm-fit .data td .btn{white-space:nowrap;overflow-wrap:normal}.tablewrap.crm-fit .action-row{flex-wrap:wrap}'
            // a list's search, filter and add button stay in one row beside its title (as in the design at full width)
            .'@media(min-width:751px){.toolbar .tools{flex-wrap:nowrap}.toolbar .tools>*{flex:0 0 auto}.toolbar .tools .filter{width:auto;max-width:220px}.toolbar .tools .btn{white-space:nowrap}}'
            // the design changes to its narrow layout below 1150px of window including its 258px sidebar; that sidebar is hidden
            // here, so the same content width (892px) keeps the design's own desktop layout
            .'@media(min-width:893px) and (max-width:1150px){.metrics{grid-template-columns:repeat(4,minmax(0,1fr))}.cols{grid-template-columns:1.6fr 1fr}.steps{grid-template-columns:repeat(4,1fr)}}</style>'.$this->onlyInAdmin('growth');
        // Before the design script: route the design's "/api/..." calls to Laravel, with the CSRF token.
        // When the database has no Growth CRM data yet but this browser kept a copy (the CRM always keeps one),
        // that copy is used and saved to the database.
        $bridge = '<script>(function(){var base='.$this->js(url('admin/crm/api')).',token='.$this->js(csrf_token()).',send=window.fetch.bind(window);'
            .'function head(h){return Object.assign({"X-CSRF-TOKEN":token,"X-Requested-With":"XMLHttpRequest","Accept":"application/json"},h||{});}'
            .'window.fetch=function(u,o){if(typeof u==="string"&&u.indexOf("/api/")===0){var load=u==="/api/state"&&!(o&&o.method);u=base+u.slice(4);o=Object.assign({},o||{});o.credentials="same-origin";o.headers=head(o.headers);'
            .'if(load)return send(u,o).then(function(r){if(!r.ok)return r;return r.clone().text().then(function(t){var own=null;try{own=localStorage.getItem("rainbowCRMData");}catch(e){}'
            .'if(t.trim()==="{}"&&own&&own.charAt(0)==="{"){send(base+"/state",{method:"PUT",credentials:"same-origin",headers:head({"Content-Type":"application/json"}),body:own});return new Response(own,{status:200,headers:{"Content-Type":"application/json"}});}return r;});});}'
            .'return send(u,o);};})();</script>';
        // After the design script: open the tab from the admin sidebar, and tell the admin page which tab is open
        $tabs = '<script>(function(){var open=showTab;function tell(t){try{if(parent!==window&&parent.crmTabOpened)parent.crmTabOpened(t,(document.getElementById("dueCount")||{}).textContent||"");}catch(e){}}'
            .'showTab=function(t){open(t);tell(t);};'
            .'function go(){var t=decodeURIComponent(location.hash.slice(1));if(t&&document.getElementById(t)&&document.querySelector(".nav[data-tab=\""+t+"\"]"))showTab(t);else tell((document.querySelector(".panel.active")||{}).id);}'
            .'go();window.addEventListener("hashchange",go);'
            .'var due=document.getElementById("dueCount");if(due)new MutationObserver(function(){tell((document.querySelector(".panel.active")||{}).id);}).observe(due,{childList:true,characterData:true,subtree:true,attributes:true});'
            // A CRM pop-up (Add / Edit ...) dims the whole admin screen, not only the CRM area
            .'var back=document.getElementById("modalBack");if(back)new MutationObserver(function(){try{if(parent!==window&&parent.crmModal)parent.crmModal(back.classList.contains("show"));}catch(e){}}).observe(back,{attributes:true,attributeFilter:["class"]});'
            .'window.crmCloseModal=function(){closeModal();};'
            // Export Excel: the latest records are saved first, then the Excel file is downloaded
            .'window.crmExportExcel=function(){var go=function(){var l=document.createElement("a");l.href='.$this->js(route('erp.crm.excel')).';l.download="";document.body.appendChild(l);l.click();l.remove();toast("Excel file is downloading");};'
            .'try{fetch("/api/state",{method:"PUT",headers:{"Content-Type":"application/json"},body:JSON.stringify(db)}).then(go,go);}catch(e){go();}};'
            .'function fit(){document.querySelectorAll(".tablewrap").forEach(function(w){if(!w.offsetParent)return;w.classList.remove("crm-fit");if(w.scrollWidth>w.clientWidth+1)w.classList.add("crm-fit");});}'
            .'var ft=null;function later(){clearTimeout(ft);ft=setTimeout(fit,30);}window.addEventListener("resize",later);'
            .'document.querySelectorAll(".data tbody").forEach(function(b){new MutationObserver(later).observe(b,{childList:true});});'
            .'var st=showTab;showTab=function(t){st(t);later();};later();})();</script>';

        foreach (self::GROWTH_TEXT as $from => $to) {
            $html = $this->once($html, $from, $to);
        }
        $html = $this->once($html, '<script>', $bridge.'<script>');
        $html = $this->once($html, '</script></body>', '</script>'.$tabs.$this->noAutofill().'</body>');
        $html = $this->once($html, '</head>', $embed.'</head>');
        return $this->html($html);
    }

    // Marketing CRM itself (shown in the admin page's frame)
    public function marketingApp(){
        $html = $this->design('marketing');

        $embed = '<style>.sidebar{display:none!important}.notice{display:none!important}#sampleBtn,#newContactTop{display:none!important}'
            // narrow layout of the design starts at 1100px of window including its 246px sidebar (hidden here): same content width, 854px
            .'@media(min-width:855px) and (max-width:1100px){.stats{grid-template-columns:repeat(4,minmax(0,1fr))}.grid2{grid-template-columns:1.25fr 1fr}}</style>'.$this->onlyInAdmin('marketing');
        // Before the design script: its browser-storage key is answered with the database copy, and every save
        // also goes to the database (a browser copy is kept too, as the design does). When the database has no
        // Marketing CRM data yet but this browser kept a copy, that copy is used and saved to the database.
        $store = '<script>(function(){var KEY="rainbow_crm_demo_v1",data='.$this->js($this->stored('marketing')).',url='.$this->js(route('erp.marketingCrm.saveState')).',token='.$this->js(csrf_token()).',timer=null,S=Storage.prototype,get=S.getItem,set=S.setItem;'
            .'function mine(s,k){try{return s===window.localStorage&&k===KEY;}catch(e){return false;}}'
            .'function push(){timer=null;var body=data;if(!body)return;fetch(url,{method:"PUT",credentials:"same-origin",keepalive:body.length<60000,headers:{"Content-Type":"application/json","Accept":"application/json","X-CSRF-TOKEN":token,"X-Requested-With":"XMLHttpRequest"},body:body})'
            .'.then(function(r){if(!r.ok)throw 0;}).catch(function(){try{if(parent.toast)parent.toast("Marketing CRM could not save to the server. Please check the connection or log in again.");}catch(e){}});}'
            .'if(data===null){try{var own=get.call(window.localStorage,KEY);if(own&&own.charAt(0)==="{"){data=own;timer=setTimeout(push,50);}}catch(e){}}'
            .'S.getItem=function(k){return mine(this,k)?data:get.apply(this,arguments);};'
            .'S.setItem=function(k,v){if(mine(this,k)){data=String(v);try{set.call(this,k,v);}catch(e){}clearTimeout(timer);timer=setTimeout(push,400);return;}return set.apply(this,arguments);};'
            .'window.addEventListener("pagehide",function(){if(timer){clearTimeout(timer);push();}});})();</script>';
        // After the design script: open the page from the admin sidebar, tell the admin page which page is open,
        // and dim the whole admin screen while a pop-up is open
        $tabs = '<script>(function(){'
            // "+ New Contact" sits in the search row, just left of the stage filter
            .'var nb=document.getElementById("newContact2"),sf=document.getElementById("statusFilter");if(nb&&sf){var g=document.createElement("div");g.style.cssText="display:flex;gap:10px;align-items:center";sf.parentNode.insertBefore(g,sf);nb.style.whiteSpace="nowrap";g.appendChild(nb);g.appendChild(sf);}'
            .'function now(){var a=document.querySelector(".nav.active");return a?a.dataset.page:"";}'
            .'function tell(){try{if(parent!==window&&parent.crmTabOpened)parent.crmTabOpened(now(),"");}catch(e){}}'
            .'function go(){var t=decodeURIComponent(location.hash.slice(1)),b=t&&document.querySelector(".nav[data-page=\""+t+"\"]");if(b&&now()!==t)b.click();else tell();}'
            .'document.querySelectorAll(".nav").forEach(function(n){new MutationObserver(tell).observe(n,{attributes:true,attributeFilter:["class"]});});'
            .'go();window.addEventListener("hashchange",go);'
            .'var m=document.getElementById("modal");if(m)new MutationObserver(function(){try{if(parent!==window&&parent.crmModal)parent.crmModal(m.classList.contains("show"));}catch(e){}}).observe(m,{attributes:true,attributeFilter:["class"]});'
            .'window.crmCloseModal=function(){var c=document.getElementById("closeModal");if(c)c.click();};})();</script>';

        // The design's "demo / this browser only" words are not true here (data is in the database); only the words change
        foreach (self::MARKETING_TEXT as $from => $to) {
            $html = $this->once($html, $from, $to);
        }
        $html = $this->once($html, '<script>', $store.'<script>');
        $html = $this->once($html, '</script></body>', '</script>'.$tabs.$this->noAutofill().'</body>');
        $html = $this->once($html, '</head>', $embed.'</head>');
        return $this->html($html);
    }

    // Growth CRM words removed on request (the rest of the design is unchanged)
    const GROWTH_TEXT = [
        '<button class="btn" onclick="exportJSON()">↓ Export Full JSON Backup</button>' => '<button class="btn" onclick="exportJSON()">↓ Export Full JSON Backup</button><button class="btn secondary" onclick="crmExportExcel()">↓ Export Excel (.xlsx)</button>',
        '<div class="notice">WhatsApp, Email ও SMS-এর মেসেজ ড্রাফট ও ব্যক্তিগত লিংক প্রস্তুত হবে। একসঙ্গে স্বয়ংক্রিয়ভাবে পাঠাতে WhatsApp Business Platform, Email API ও অনুমোদিত SMS gateway সংযোগ প্রয়োজন। ডেমো নিজে থেকে বার্তা পাঠায় না।</div>' => '<!--crm:campaign-notice-->',
    ];

    const MARKETING_TEXT = [
        '<span>● Demo Mode</span>' => '<span>● Live</span>',
        'This standalone HTML demo stores records in this browser only. No live student database, email, SMS or WhatsApp service is connected. Do not enter real personal information in this demo.'
            => 'Records are saved in the Rainbow Automation database and shared with all admins. No email, SMS or WhatsApp service is connected yet.',
        'Standalone frontend demonstration' => 'Admin panel',
        '© Rainbow Automation · Marketing & CRM demo. Real integration requires secure server authentication, a central database, role permissions, audit logs and data protection controls.'
            => '© Rainbow Automation · Marketing & CRM. Records are saved in the central database; only signed-in admins can open them.',
        'Export saved demo data for analysis.' => 'Export saved CRM data for analysis.',
        'Clear Browser Demo Data' => 'Clear All CRM Data',
        "confirm('Permanently clear all demo records saved in this browser?')" => "confirm('Permanently clear ALL Marketing CRM records from the database for every admin?')",
        "toast('Browser demo records cleared')" => "toast('All CRM records cleared')",
        "toast('Demo record saved in this browser')" => "toast('Record saved')",
        "confirm('Append fictional sample entries to current demo records?')" => "confirm('Append fictional sample entries to current CRM records?')",
    ];

    // The design asks whether it runs on a server and the user is signed in (the admin login already checked that)
    public function session(){
        return response()->json(['server' => true, 'authenticated' => true]);
    }

    public function state(){
        return response($this->stored('growth') ?: '{}')->header('Content-Type', 'application/json')->header('Cache-Control', 'no-store, private');
    }

    public function saveState(Request $r){
        return $this->save('growth', $r);
    }

    public function marketingSaveState(Request $r){
        return $this->save('marketing', $r);
    }

    // Growth CRM → Settings → "Export Excel": all saved CRM records as one Excel file, one sheet per list
    const GROWTH_SHEETS = ['clients' => 'Clients', 'leads' => 'Leads', 'followups' => 'Follow-ups', 'students' => 'Training Students', 'courses' => 'Courses',
        'campaigns' => 'Campaigns', 'tenders' => 'e-GP Tenders', 'rndProjects' => 'R&D Projects', 'gifts' => 'Client Gifts', 'strategies' => 'Strategies'];

    public function excel(){
        $data = json_decode($this->stored('growth') ?: '{}', true) ?: [];
        $book = new \App\Support\XlsxWriter();
        $lists = self::GROWTH_SHEETS + array_combine(array_keys($data), array_keys($data));
        foreach ($lists as $key => $title) {
            $rows = $data[$key] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || ($rows && !is_array($rows[0]))) {
                continue;
            }
            $cols = [];
            foreach ($rows as $row) {
                foreach (array_keys((array) $row) as $c) {
                    if ($c !== 'id' && !in_array($c, $cols, true)) $cols[] = $c;
                }
            }
            $sheet = [array_map(fn ($c) => ucwords(str_replace('_', ' ', preg_replace('/(?<!^)[A-Z]/', ' $0', $c))), $cols ?: ['No records'])];
            foreach ($rows as $row) {
                $sheet[] = array_map(fn ($c) => $this->cell($row[$c] ?? ''), $cols);
            }
            $book->sheet(is_string($title) && $title !== $key ? $title : ucfirst($key), $sheet);
        }
        return response()->download($book->save(), 'rainbow-growth-crm-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }

    // Amounts become numbers in Excel; phone numbers and codes (leading 0, long digits) stay text
    private function cell($v){
        if (is_string($v) && preg_match('/^-?(0|[1-9]\d{0,13})(\.\d+)?$/', $v)) {
            return $v + 0;
        }
        return $v;
    }

    // "Sign out" in Growth CRM → Settings: signs the admin out (the page then shows the admin login)
    public function logout(Request $r){
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return response()->json(['ok' => true]);
    }

    private function stored($name){
        return DB::table('crm_states')->where('name', $name)->value('data');
    }

    private function save($name, Request $r){
        $body = $r->getContent();
        if(strlen($body) > self::MAX_BYTES){
            return response()->json(['ok' => false, 'error' => 'The CRM data is too large.'], 413);
        }
        $data = json_decode($body, true);
        if(!is_array($data) || array_is_list($data)){
            return response()->json(['ok' => false, 'error' => 'Invalid CRM data.'], 422);
        }
        DB::table('crm_states')->updateOrInsert(['name' => $name], ['data' => $body, 'updated_by' => Auth::id(), 'updated_at' => now(), 'created_at' => DB::raw('coalesce(created_at, now())')]);
        return response()->json(['ok' => true]);
    }

    // Changes when the design or this file changes, so a browser never keeps an old copy of the CRM
    private function version($name){
        return substr(md5(filemtime(resource_path(self::CRMS[$name]['file'])).'-'.filemtime(__FILE__)), 0, 8);
    }

    // Chrome fills the saved admin login e-mail into the CRM search boxes, so a list shows only what matches it
    // (e.g. one contact after a save). Search boxes are not login fields: such a fill is cleared, typing still works.
    private function noAutofill(){
        return '<script>(function(){var boxes=[];document.querySelectorAll("input.search").forEach(function(i){i.setAttribute("autocomplete","off");i.setAttribute("type","search");i.setAttribute("name","crm-find-"+(i.id||"x"));'
            .'var b={i:i,mine:"",typed:false};boxes.push(b);'
            .'["keydown","paste","cut","drop"].forEach(function(t){i.addEventListener(t,function(){b.typed=true;});});'
            .'i.addEventListener("input",function(e){if(b.typed||e.inputType||!e.isTrusted)b.mine=i.value;else{i.value=b.mine;}b.typed=false;},true);});'
            // what the admin typed stays; a value put there by the browser is taken out before a save or a click
            .'function check(ev){boxes.forEach(function(b){if(b.i.value!==b.mine){b.i.value=b.mine;if(ev)b.i.dispatchEvent(new Event("input",{bubbles:true}));}});}'
            .'document.addEventListener("submit",function(){check(false);},true);'
            .'document.addEventListener("click",function(){check(true);},true);'
            .'setTimeout(function(){check(true);},300);})();</script>';
    }

    private function design($name){
        return file_get_contents(resource_path(self::CRMS[$name]['file']));
    }

    // Opened on its own (not in the admin page), the CRM goes to its admin page
    private function onlyInAdmin($name){
        return '<script>if(window.top===window.self)location.replace('.$this->js(route(self::CRMS[$name]['page'])).'+location.hash);</script>';
    }

    private function js($value){
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private function html($html){
        return response($html)->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    // Insert at the one expected place; the page must not change silently if a design file changes
    private function once($html, $needle, $replace){
        abort_unless(substr_count($html, $needle) === 1, 500, 'CRM design file changed: '.$needle);
        return str_replace($needle, $replace, $html);
    }
}
