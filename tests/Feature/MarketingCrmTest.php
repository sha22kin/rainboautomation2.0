<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Marketing CRM: the design file is served unchanged in the admin page; its browser-storage data is saved in crm_states.
class MarketingCrmTest extends TestCase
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

    public function test_only_admins_open_it(): void
    {
        $this->get('/admin/marketing-crm')->assertRedirect();
        $this->get('/admin/marketing-crm/app')->assertRedirect();
        $this->putJson('/admin/marketing-crm/api/state', ['contacts' => []])->assertUnauthorized();
    }

    public function test_admin_page_has_the_frame_and_the_open_menu(): void
    {
        $page = $this->actingAs($this->admin())->get('/admin/marketing-crm')->assertOk()->getContent();
        $this->assertStringContainsString('id="crmFrame"', $page);
        $this->assertStringContainsString(route('erp.marketingCrm.app'), $page);
        $this->assertStringContainsString('data-menu="mcrmMenu"', $page);
        $this->assertMatchesRegularExpression('#<div class="navgroup open" id="mcrmMenu"><button type="button" class="navbtn active"#', $page);
        $this->assertMatchesRegularExpression('#<div class="navgroup " id="crmMenu">#', $page);
    }

    public function test_frame_is_the_design_file_with_only_the_storage_bridge(): void
    {
        $design = file_get_contents(resource_path('crm/marketing-crm.html'));
        $page = $this->actingAs($this->admin())->get('/admin/marketing-crm/app')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->getContent();
        $added = [];
        preg_match('#<style>\.sidebar\{display:none!important\}\.notice\{display:none!important\}\#sampleBtn,\#newContactTop\{display:none!important\}@media.*?</style><script>if\(window\.top.*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var KEY="rainbow_crm_demo_v1".*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var nb=.*?</script>#s', $page, $added[]);
        preg_match('#<script>\(function\(\)\{var boxes=\[\];document\.querySelectorAll\("input\.search"\).*?</script>#s', $page, $added[]);
        $restored = $page;
        foreach ($added as $m) {
            $this->assertNotEmpty($m);
            $restored = str_replace($m[0], '', $restored);
        }
        $this->assertStringNotContainsString('Demo Mode', $page);
        $this->assertStringNotContainsString('in this browser only', $page);
        // only the listed words differ from the design
        foreach (\App\Http\Controllers\Cms\CrmController::MARKETING_TEXT as $from => $to) {
            $restored = str_replace($to, $from, $restored);
        }
        $this->assertSame($design, $restored);
    }

    public function test_data_is_saved_and_given_back_to_the_crm(): void
    {
        DB::table('crm_states')->delete();
        $admin = $this->admin();
        $this->assertStringContainsString('data=null', $this->actingAs($admin)->get('/admin/marketing-crm/app')->getContent());

        $data = ['contacts' => [['id' => 'm1', 'name' => 'Lead </script><b>X', 'stage' => 'New Inquiry']], 'followups' => [], 'campaigns' => []];
        $this->actingAs($admin)->putJson('/admin/marketing-crm/api/state', $data)->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, DB::table('crm_states')->where('name', 'marketing')->count());

        $page = $this->actingAs($admin)->get('/admin/marketing-crm/app')->getContent();
        $this->assertStringContainsString('Lead \\u003C', $page, 'saved data is given back, safely escaped');
        $this->assertStringContainsString('New Inquiry', $page);
        $this->assertStringNotContainsString('Lead </script><b>X', $page);

        // Growth CRM data is kept apart
        $this->actingAs($admin)->putJson('/admin/crm/api/state', ['clients' => [['id' => 'g1', 'name' => 'Growth Only']]])->assertOk();
        $this->assertSame(2, DB::table('crm_states')->count());
        $this->actingAs($admin)->getJson('/admin/crm/api/state')->assertJsonPath('clients.0.name', 'Growth Only');
        $this->assertStringNotContainsString('Growth Only', $this->actingAs($admin)->get('/admin/marketing-crm/app')->getContent());

        $this->actingAs($admin)->putJson('/admin/marketing-crm/api/state', [1, 2])->assertStatus(422);
    }

    public function test_sidebar_order_growth_then_marketing_then_website(): void
    {
        $page = $this->actingAs($this->admin())->get('/admin')->assertOk()->getContent();
        $growth = strpos($page, 'id="crmMenu"');
        $marketing = strpos($page, 'id="mcrmMenu"');
        $website = strpos($page, 'id="websiteMenu"');
        $this->assertTrue($growth < $marketing && $marketing < $website);
        foreach (['dashboard' => 'Overview', 'contacts' => 'Student &amp; Lead Database', 'birthdays' => 'Birthday Reminders', 'followups' => 'Admission Follow-ups', 'campaigns' => 'Campaign Management', 'reports' => 'Reports &amp; Export'] as $tab => $label) {
            $this->assertStringContainsString(route('erp.marketingCrm').'#'.$tab, $page);
            $this->assertStringContainsString($label, $page);
        }
    }
}
