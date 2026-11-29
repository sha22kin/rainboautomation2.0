<?php

namespace Tests\Feature;

use App\Models\StudentAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Growth CRM: the design file is served unchanged behind the admin login, and its data is saved in crm_states.
class GrowthCrmTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['translate.googleapis.com/*' => Http::response([[['অনুবাদ', 'x']]], 200)]);
    }

    private function admin(): User
    {
        return User::where('admin', 1)->where('status', 1)->firstOrFail();
    }

    public function test_only_admins_open_the_crm(): void
    {
        $this->get('/admin/crm')->assertRedirect();
        $this->get('/admin/crm/app')->assertRedirect();
        $this->getJson('/admin/crm/api/state')->assertUnauthorized();
        $this->putJson('/admin/crm/api/state', ['clients' => []])->assertUnauthorized();

        $student = tap(StudentAccount::create(['name' => 'Crm Student', 'email' => 'crm-student@example.com', 'phone' => '01712340441', 'phone_key' => '01712340441', 'password' => 'secret123']), fn ($a) => $a->forceFill(['approved_at' => now()])->save());
        $this->actingAs($student, 'student')->get('/admin/crm')->assertRedirect();
    }

    public function test_admin_page_shows_the_crm_with_the_admin_sidebar(): void
    {
        $page = $this->actingAs($this->admin())->get('/admin/crm')->assertOk()->getContent();
        $this->assertStringContainsString('id="sidebar"', $page);
        $this->assertStringContainsString('id="crmFrame"', $page);
        $this->assertStringContainsString(route('erp.crm.app'), $page);
        $this->assertMatchesRegularExpression('#<div class="navgroup open" id="crmMenu"><button type="button" class="navbtn active"#', $page);
        $this->assertStringContainsString('Growth CRM', $page);
    }

    public function test_crm_frame_is_the_design_file_with_only_the_bridge(): void
    {
        $design = file_get_contents(resource_path('crm/growth-crm.html'));
        $page = $this->actingAs($this->admin())->get('/admin/crm/app')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->getContent();

        $this->assertStringContainsString(url('admin/crm/api'), $page);
        $this->assertStringContainsString('.side{display:none!important}', $page);
        // Everything of the design is still there, unchanged: only the embed style, the API bridge and the tab script are added
        $added = [];
        preg_match('#<style>\.side\{display:none!important\}.*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var base=.*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var open=showTab;.*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var boxes=\[\];document\.querySelectorAll\("input\.search"\).*?</script>#s', $page, $added[]);
        $restored = $page;
        foreach ($added as $m) {
            $this->assertNotEmpty($m);
            $restored = str_replace($m[0], '', $restored);
        }
        $this->assertStringNotContainsString('WhatsApp Business Platform, Email API', $page);
        foreach (\App\Http\Controllers\Cms\CrmController::GROWTH_TEXT as $from => $to) {
            $restored = str_replace($to, $from, $restored);
        }
        $this->assertSame($design, $restored);
    }

    public function test_data_is_saved_and_loaded(): void
    {
        DB::table('crm_states')->delete();
        $admin = $this->admin();
        $this->actingAs($admin)->getJson('/admin/crm/api/session')->assertOk()->assertExactJson(['server' => true, 'authenticated' => true]);
        $this->assertSame('{}', $this->actingAs($admin)->get('/admin/crm/api/state')->assertOk()->getContent());

        $data = ['clients' => [['id' => 'c1', 'name' => 'Test Client Ltd', 'division' => 'Solar']], 'leads' => [], 'campaigns' => [], 'gifts' => []];
        $this->actingAs($admin)->putJson('/admin/crm/api/state', $data)->assertOk()->assertJson(['ok' => true]);
        $this->actingAs($admin)->getJson('/admin/crm/api/state')->assertOk()->assertJson($data);

        // Saving again updates the one stored copy
        $data['clients'][] = ['id' => 'c2', 'name' => 'Second Client'];
        $this->actingAs($admin)->putJson('/admin/crm/api/state', $data)->assertOk();
        $this->assertSame(1, DB::table('crm_states')->count());
        $this->assertSame($admin->id, (int) DB::table('crm_states')->value('updated_by'));
        $this->actingAs($admin)->getJson('/admin/crm/api/state')->assertJsonPath('clients.1.name', 'Second Client');
    }

    public function test_bad_data_is_refused(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->call('PUT', '/admin/crm/api/state', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertStatus(422);
        $this->actingAs($admin)->putJson('/admin/crm/api/state', [1, 2, 3])->assertStatus(422);
    }

    public function test_admin_sidebar_has_growth_crm_above_website(): void
    {
        $page = $this->actingAs($this->admin())->get('/admin')->assertOk()->getContent();
        $crm = strpos($page, 'id="crmMenu"');
        $website = strpos($page, 'id="websiteMenu"');
        $this->assertNotFalse($crm);
        $this->assertTrue($crm < $website, 'Growth CRM comes before Website');
        foreach (['clients' => 'Client Management', 'leads' => 'Lead Pipeline', 'tenders' => 'e-GP Tender Tracker', 'gifts' => 'Client Gift Management', 'settings' => 'Settings &amp; Data'] as $tab => $label) {
            $this->assertStringContainsString(route('erp.crm').'#'.$tab, $page);
            $this->assertStringContainsString($label, $page);
        }
    }

    public function test_excel_export_has_a_sheet_per_list(): void
    {
        $this->get('/admin/crm/export/excel')->assertRedirect();
        DB::table('crm_states')->where('name', 'growth')->delete();
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/admin/crm/api/state', [
            'clients' => [['id' => 'c1', 'name' => 'Tech <Client> & Co', 'phone' => '01700000001', 'lastContact' => '2026-11-29']],
            'leads' => [['id' => 'l1', 'title' => '=HYPERLINK("x")', 'value' => '850000']],
        ])->assertOk();
        $this->assertStringContainsString('crmExportExcel()', $this->actingAs($admin)->get('/admin/crm/app')->getContent());

        $res = $this->actingAs($admin)->get('/admin/crm/export/excel')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($res->getFile()->getPathname()) === true);
        $book = $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('name="Clients"', $book);
        $this->assertStringContainsString('name="Leads"', $book);
        $clients = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Last Contact', $clients);
        $this->assertStringContainsString('Tech &lt;Client&gt; &amp; Co', $clients);
        $this->assertStringContainsString('<t xml:space="preserve">01700000001</t>', $clients, 'phone stays text');
        $leads = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('<v>850000</v>', $leads, 'amount is a number');
        $this->assertStringNotContainsString('<f>', $leads, 'never a formula');
        $zip->close();
    }
}
