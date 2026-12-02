<?php

use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Roles & permissions for the whole admin (App\Support\Access): a Super Admin role and the default roles
// Admin, Moderator and Editor. Existing roles keep what they had and keep the ERP / CRM pages they could already
// open (those pages had no permission check before). Admins without a role get Admin; the first admin becomes
// Super Admin.
return new class extends Migration
{
    public function up(): void
    {
        if(!Schema::hasColumn('permissions', 'is_super')){
            Schema::table('permissions', function (Blueprint $table) {
                $table->boolean('is_super')->default(false)->after('permission')->comment('Super Admin: every permission, cannot be changed or deleted');
            });
        }

        $all = Access::everything();
        $erp = array_filter($all, fn ($g) => str_starts_with($g, 'erp') || in_array($g, ['growthCrm', 'marketingCrm', 'studentAccounts', 'courseRequests']), ARRAY_FILTER_USE_KEY);
        $now = now();

        // Existing roles: their website permissions stay; the ERP / CRM pages stay open to them; admin user / role
        // editing keeps the meaning of the old "add / suspend" switches
        foreach(DB::table('permissions')->where('status', 'active')->where('is_super', false)->get() as $role){
            $perm = json_decode($role->permission, true) ?: [];
            $perm = $erp + $perm;
            if(!empty($perm['adminUsers']['add']) || !empty($perm['adminUsers']['suspend'])) $perm['adminUsers']['update'] = 'on';
            if(!empty($perm['adminUsers']['suspend'])) $perm['adminUsers']['delete'] = 'on';
            if(!empty($perm['adminRoles']['add'])) $perm['adminRoles']['update'] = 'on';
            DB::table('permissions')->where('id', $role->id)->update(['permission' => json_encode(Access::clean($perm)), 'updated_at' => $now]);
        }

        $super = DB::table('permissions')->where('is_super', true)->value('id') ?: DB::table('permissions')->insertGetId([
            'name' => 'Super Admin', 'permission' => json_encode($all), 'is_super' => true, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $pick = function (array $spec) use ($all) {
            $out = [];
            foreach($spec as $g => $actions){
                foreach($actions === '*' ? array_keys($all[$g]) : $actions as $a) $out[$g][$a] = 'on';
            }
            return Access::clean($out);
        };
        $views = [];
        foreach(array_keys($erp) as $g){
            $views[$g] = in_array($g, ['studentAccounts', 'courseRequests']) ? ['list'] : ['view'];
        }

        // Admin: everything except changing roles and resetting the ERP to sample data
        $admin = $all;
        unset($admin['adminRoles']['add'], $admin['adminRoles']['update'], $admin['adminRoles']['delete'], $admin['erpSettings']['reset']);
        // Moderator: sees every page, follows up students and inquiries, works in the CRMs; deletes nothing
        $moderator = $pick(array_merge_recursive($views, [
            'erpInquiries' => ['create', 'edit'], 'erpStudents' => ['create', 'edit'], 'erpAttendance' => ['create', 'edit'], 'erpBatches' => ['edit'],
            'studentAccounts' => ['edit'], 'courseRequests' => ['edit'], 'growthCrm' => ['edit'], 'marketingCrm' => ['edit'],
            'pages' => ['list'], 'posts' => ['list', 'add'], 'postsOther' => ['comments'], 'medies' => ['list'],
        ]));
        // Editor: website content (pages, blog, services, media, sliders ...) and the course texts; deletes nothing
        $editor = $pick([
            'erpDashboard' => ['view'], 'erpCourses' => ['view', 'edit'], 'erpCategories' => ['view'],
            'pages' => ['list', 'add'], 'posts' => ['list', 'add'], 'postsOther' => ['category', 'tags', 'comments'], 'services' => ['list', 'add'],
            'servicesOthers' => ['category'], 'medies' => ['list', 'add'], 'sliders' => ['list', 'add'], 'galleries' => ['list', 'add'],
            'clients' => ['list', 'add'], 'brands' => ['list', 'add'], 'menus' => ['list', 'add'],
        ]);
        $ids = [];
        foreach(['Admin' => $admin, 'Moderator' => $moderator, 'Editor' => $editor] as $name => $perm){
            $ids[$name] = DB::table('permissions')->where('status', 'active')->where('name', $name)->value('id') ?: DB::table('permissions')->insertGetId([
                'name' => $name, 'permission' => json_encode($perm), 'is_super' => false, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // The first active admin is the Super Admin; admins without a role become Admin
        if(!DB::table('users')->where('admin', true)->where('permission_id', $super)->exists()){
            $first = DB::table('users')->where('admin', true)->where('status', 1)->orderBy('id')->value('id');
            if($first) DB::table('users')->where('id', $first)->update(['permission_id' => $super]);
        }
        $known = DB::table('permissions')->where('status', 'active')->pluck('id');
        DB::table('users')->where('admin', true)->where(fn ($q) => $q->whereNull('permission_id')->orWhereNotIn('permission_id', $known))->update(['permission_id' => $ids['Admin']]);
    }

    public function down(): void
    {
        // Users of the Super Admin role go back to the first role; the default roles stay (they may be in use)
        $super = DB::table('permissions')->where('is_super', true)->value('id');
        if($super){
            $fallback = DB::table('permissions')->where('status', 'active')->where('is_super', false)->orderBy('id')->value('id');
            DB::table('users')->where('permission_id', $super)->update(['permission_id' => $fallback]);
            DB::table('permissions')->where('id', $super)->delete();
        }
        if(Schema::hasColumn('permissions', 'is_super')){
            Schema::table('permissions', fn (Blueprint $table) => $table->dropColumn('is_super'));
        }
    }
};
