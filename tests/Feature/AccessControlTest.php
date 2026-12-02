<?php

namespace Tests\Feature;

use App\Models\Erp\Student;
use App\Models\Permission;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Roles & permissions of the whole admin (Settings & Access)
class AccessControlTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['translate.googleapis.com/*' => Http::response([[['অনুবাদ', 'x']]], 200)]);
    }

    private function role($name): Permission
    {
        return Permission::where('status', 'active')->where('name', $name)->firstOrFail();
    }

    private function adminWith(Permission $role, $email = null): User
    {
        $user = new User(['name' => 'Access '.$role->name, 'email' => $email ?: 'access-'.uniqid().'@example.com', 'password' => Hash::make('secret-pass')]);
        $user->admin = 1;
        $user->status = 1;
        $user->permission_id = $role->id;
        $user->save();
        return $user->refresh();
    }

    private function customRole(array $perm, $name = null): Permission
    {
        $role = new Permission();
        $role->name = $name ?: 'Test role '.uniqid();
        $role->permission = json_encode($perm);
        $role->status = 'active';
        $role->save();
        return $role;
    }

    public function test_default_roles_exist_and_super_admin_has_everything(): void
    {
        $super = Access::superRole();
        $this->assertNotNull($super);
        $this->assertTrue($super->is_super);
        foreach (['Admin', 'Moderator', 'Editor'] as $name) {
            $this->assertNotNull($this->role($name));
        }
        $this->assertTrue(User::where('admin', 1)->where('permission_id', $super->id)->exists(), 'there is a Super Admin user');
        $this->assertSame(0, User::where('admin', 1)->whereNull('permission_id')->count(), 'every admin has a role');

        $u = $this->adminWith($super);
        foreach (Access::groups() as $g => $actions) {
            foreach ($actions as $a) {
                $this->assertTrue(Access::can($g, $a, $u));
            }
        }
    }

    public function test_access_page_lists_users_and_roles(): void
    {
        $this->actingAs($this->adminWith(Access::superRole()));
        $this->get('/admin/access')->assertOk()->assertSee('Admin Users')->assertSee('Roles &amp; Permissions', false)
            ->assertSee('Moderator')->assertSee('Editor')->assertSee('Protected');
        $this->get('/admin/settings')->assertOk()->assertSee('id="admin-users"', false)->assertSee('id="roles"', false)->assertDontSee('Planned Access Levels');
        $this->get('/admin/access/roles/'.$this->role('Editor')->id.'/edit')->assertOk()->assertSee('name="permission[pages][add]"', false);
    }

    public function test_pages_and_actions_follow_the_role(): void
    {
        $role = $this->customRole(['erpDashboard' => ['view' => 'on'], 'erpStudents' => ['view' => 'on', 'edit' => 'on'], 'growthCrm' => ['view' => 'on']]);
        $this->actingAs($this->adminWith($role));

        $this->get('/admin')->assertOk();
        $this->get('/admin/students')->assertOk()->assertSee('data-deny="create delete"', false);
        $this->get('/admin/fees')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/access')->assertForbidden();
        $this->get('/admin/marketing-crm')->assertForbidden();

        $before = Student::count();
        $this->post('/admin/records/student', ['name' => 'Not Allowed', 'phone' => '01799911111'])->assertForbidden();
        $this->assertSame($before, Student::count());
        $student = Student::first();
        if ($student) {
            $this->post('/admin/records/student/'.$student->id.'/delete')->assertForbidden();
            $this->assertNotNull($student->fresh());
        }

        // Growth CRM view only: saving is refused
        $this->get('/admin/crm')->assertOk();
        $this->putJson('/admin/crm/api/state', ['clients' => []])->assertForbidden();
        $this->get('/admin/crm/export/excel')->assertForbidden();

        // Sidebar shows only allowed pages
        $html = $this->get('/admin/students')->getContent();
        $this->assertStringContainsString(route('erp.listing', 'students'), $html);
        $this->assertStringNotContainsString(route('erp.listing', 'fees'), $html);
        $this->assertStringNotContainsString('id="mcrmMenu"', $html);
        $this->assertStringContainsString('id="crmMenu"', $html);
    }

    public function test_no_dashboard_opens_the_first_allowed_page(): void
    {
        $this->actingAs($this->adminWith($this->customRole(['erpFees' => ['view' => 'on']])));
        $this->get('/admin')->assertRedirect(route('erp.listing', 'fees'));
    }

    public function test_website_pages_follow_the_role(): void
    {
        $this->actingAs($this->adminWith($this->role('Editor')));
        $this->get('/admin/website/pages')->assertOk();
        $this->get('/admin/website/users/customer')->assertStatus(401);
        $this->get('/admin/website/setting/general')->assertStatus(401);
        $this->get('/admin/website/student-accounts')->assertStatus(401);
    }

    public function test_registered_students_have_their_own_permission(): void
    {
        $this->actingAs($this->adminWith($this->customRole(['studentAccounts' => ['list' => 'on'], 'erpDashboard' => ['view' => 'on']])));
        $this->get('/admin/website/student-accounts')->assertOk();
        $this->get('/admin/website/course-requests')->assertStatus(401);
        $this->post('/admin/website/student-accounts/block/999999')->assertStatus(401);
    }

    public function test_super_admin_cannot_be_deleted_suspended_or_moved(): void
    {
        $superUser = $this->adminWith(Access::superRole());
        $me = $this->adminWith(Access::superRole());
        $this->actingAs($me);

        $this->post('/admin/access/users/'.$superUser->id.'/delete')->assertRedirect();
        $this->assertTrue((bool) $superUser->fresh()->admin);

        $this->post('/admin/access/users/'.$superUser->id, ['name' => 'Renamed', 'email' => $superUser->email, 'role' => $this->role('Editor')->id])->assertRedirect(route('erp.access'));
        $fresh = $superUser->fresh();
        $this->assertSame('Renamed', $fresh->name);
        $this->assertSame(Access::superRole()->id, $fresh->permission_id, 'still Super Admin');
        $this->assertSame(1, (int) $fresh->status, 'still active');

        // The Super Admin role itself
        $super = Access::superRole();
        $this->post('/admin/access/roles/'.$super->id, ['name' => 'Hacked', 'permission' => []])->assertRedirect();
        $this->assertSame('Super Admin', $super->fresh()->name);
        $this->post('/admin/access/roles/'.$super->id.'/delete')->assertRedirect();
        $this->assertNotNull($super->fresh());
    }

    public function test_admin_cannot_touch_super_admin_or_give_more_than_it_has(): void
    {
        $superUser = $this->adminWith(Access::superRole());
        $this->actingAs($this->adminWith($this->role('Admin')));

        $this->get('/admin/access/users/'.$superUser->id.'/edit')->assertForbidden();
        $this->post('/admin/access/users/'.$superUser->id.'/delete')->assertRedirect();
        $this->assertTrue((bool) $superUser->fresh()->admin);

        // Cannot make someone Super Admin
        $this->post('/admin/access/users', ['name' => 'New One', 'email' => 'access-new-one@example.com', 'role' => Access::superRole()->id, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'status' => 1])->assertStatus(422);
        $this->assertNull(User::where('email', 'access-new-one@example.com')->first());

        // Admin role cannot edit roles (only view them)
        $this->get('/admin/access/roles/create')->assertForbidden();
    }

    public function test_add_edit_and_remove_an_admin_user(): void
    {
        $this->actingAs($this->adminWith(Access::superRole()));
        $mod = $this->role('Moderator');

        $this->post('/admin/access/users', ['name' => 'New Moderator', 'email' => 'access-mod@example.com', 'mobile' => '01799922222', 'role' => $mod->id, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'status' => 1])->assertRedirect(route('erp.access'));
        $u = User::where('email', 'access-mod@example.com')->firstOrFail();
        $this->assertTrue((bool) $u->admin);
        $this->assertSame($mod->id, $u->permission_id);
        $this->assertTrue(Hash::check('secret-pass', $u->password));
        $this->assertNull($u->password_show, 'password is not kept in plain text');

        $this->post('/admin/access/users/'.$u->id, ['name' => 'New Editor', 'email' => 'access-mod@example.com', 'role' => $this->role('Editor')->id])->assertRedirect();
        $this->assertSame($this->role('Editor')->id, $u->fresh()->permission_id);
        $this->assertSame(0, (int) $u->fresh()->status, 'unticked Active = suspended');

        $this->post('/admin/access/users/'.$u->id.'/delete')->assertRedirect(route('erp.access'));
        $this->assertFalse((bool) $u->fresh()->admin);
    }

    public function test_create_role_with_permissions_and_delete_rules(): void
    {
        $this->actingAs($this->adminWith(Access::superRole()));
        $this->post('/admin/access/roles', ['name' => 'Accountant Test', 'permission' => [
            'erpFees' => ['view' => 'on', 'create' => 'on'], 'erpExpenses' => ['view' => 'on'], 'unknown' => ['x' => 'on'],
        ]])->assertRedirect(route('erp.access'));
        $role = $this->role('Accountant Test');
        $this->assertSame(['erpFees' => ['view' => 'on', 'create' => 'on'], 'erpExpenses' => ['view' => 'on']], json_decode($role->permission, true));

        // In use: not deleted
        $this->adminWith($role);
        $this->post('/admin/access/roles/'.$role->id.'/delete')->assertRedirect();
        $this->assertNotNull($role->fresh());

        $empty = $this->customRole([], 'Empty Test Role');
        $this->post('/admin/access/roles/'.$empty->id.'/delete')->assertRedirect(route('erp.access'));
        $this->assertNull($empty->fresh());
    }

    public function test_role_editor_cannot_grant_more_than_its_own(): void
    {
        $limited = $this->customRole(['adminRoles' => ['list' => 'on', 'add' => 'on', 'update' => 'on'], 'erpFees' => ['view' => 'on']]);
        $this->actingAs($this->adminWith($limited));
        $this->post('/admin/access/roles', ['name' => 'Too Much', 'permission' => ['erpExpenses' => ['view' => 'on']]])->assertSessionHasErrors('permission');
        $this->assertNull(Permission::where('name', 'Too Much')->first());
        $this->post('/admin/access/roles', ['name' => 'Fine Role', 'permission' => ['erpFees' => ['view' => 'on']]])->assertRedirect(route('erp.access'));
    }

    public function test_old_website_user_pages_go_to_the_new_page(): void
    {
        $this->actingAs($this->adminWith(Access::superRole()));
        $this->get('/admin/website/users/admin')->assertRedirect(route('erp.access'));
        $this->get('/admin/website/users/roles')->assertRedirect(route('erp.access').'#roles');
    }
}
