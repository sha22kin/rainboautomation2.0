<?php

namespace App\Support;

use App\Models\Permission;
use Illuminate\Support\Facades\Auth;

// Roles & permissions of the whole admin (Training ERP, CRMs, Website, Access control).
// A role (permissions table) keeps its permissions as JSON: {group: {action: "on"}}. The Website groups use the
// keys the website admin pages already check (pages.add, posts.all ...); ERP / CRM groups were added the same way.
// A Super Admin role (permissions.is_super) has every permission, cannot be edited or deleted, and its users cannot be
// deleted, suspended or moved to another role.
class Access
{
    const CRUD = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'];

    // Section => [group => [label, [action => label]]]
    public static function catalog(){
        $crud = self::CRUD;
        $web = ['list' => 'View', 'add' => 'Create & Edit', 'delete' => 'Delete', 'all' => 'Everyone\'s items'];
        return [
            'Training ERP' => [
                'erpDashboard' => ['Dashboard', ['view' => 'View']],
                'erpInquiries' => ['Website Inquiries', $crud],
                'erpCourses' => ['Course Management', $crud],
                'erpCategories' => ['Course Categories', $crud],
                'erpStudents' => ['Student Admissions', $crud],
                'erpBatches' => ['Batch & Schedule', $crud],
                'erpTrainers' => ['Trainer Management', $crud],
                'erpAttendance' => ['Attendance', $crud],
                'erpFees' => ['Fees & Receipts', $crud],
                'erpExpenses' => ['Expenses & Payroll', $crud],
                'erpLabs' => ['Lab & Equipment', $crud],
                'erpCertificates' => ['Certificates', $crud],
                'erpCertificateTemplate' => ['Certificate Template', ['view' => 'View', 'edit' => 'Edit']],
                'studentAccounts' => ['Registered Students', ['list' => 'View', 'edit' => 'Approve / Block', 'delete' => 'Delete']],
                'courseRequests' => ['Course Requests', ['list' => 'View', 'edit' => 'Approve / Reject']],
                'erpReports' => ['Reports & Analytics', ['view' => 'View', 'export' => 'Export / Print']],
                'erpSettings' => ['Business Settings', ['view' => 'View', 'edit' => 'Edit', 'reset' => 'Reset Demo Data']],
            ],
            'CRM' => [
                'growthCrm' => ['Growth CRM', ['view' => 'View', 'edit' => 'Add / Edit / Delete', 'export' => 'Export Excel']],
                'marketingCrm' => ['Marketing CRM', ['view' => 'View', 'edit' => 'Add / Edit / Delete']],
            ],
            'Website' => [
                'pages' => ['Pages & Page Content', $web],
                'posts' => ['Blog Posts', $web],
                'postsOther' => ['Blog Categories, Tags & Comments', ['category' => 'Categories', 'tags' => 'Tags', 'comments' => 'Comments']],
                'services' => ['Services', $web],
                'servicesOthers' => ['Service Categories', ['category' => 'Manage']],
                'servicesCtg' => ['Service Categories (others\')', ['all' => 'Everyone\'s items']],
                'medies' => ['Media Library', $web],
                'sliders' => ['Sliders', $web],
                'galleries' => ['Galleries', $web],
                'clients' => ['Clients (logos)', $web],
                'brands' => ['Brands', $web],
                'menus' => ['Menus', $web],
                'themeSetting' => ['Theme Setting', ['list' => 'View']],
                'users' => ['Customer Users', ['list' => 'View', 'add' => 'Create', 'update' => 'Edit', 'delete' => 'Delete']],
                'subscribe' => ['Subscribers', ['list' => 'View']],
                'appsSetting' => ['Website Settings', ['general' => 'General', 'mail' => 'Mail', 'sms' => 'SMS', 'social' => 'Social']],
            ],
            'Access Control' => [
                'adminUsers' => ['Admin Users', ['list' => 'View', 'add' => 'Create', 'update' => 'Edit', 'delete' => 'Delete']],
                'adminRoles' => ['Roles & Permissions', ['list' => 'View', 'add' => 'Create', 'update' => 'Edit', 'delete' => 'Delete']],
            ],
        ];
    }

    // group => [action, ...] of every permission
    public static function groups(){
        $all = [];
        foreach(static::catalog() as $groups){
            foreach($groups as $g => [, $actions]){
                $all[$g] = array_keys($actions);
            }
        }
        return $all;
    }

    // Permission JSON with every permission on (Super Admin)
    public static function everything(){
        return array_map(fn ($actions) => array_fill_keys($actions, 'on'), static::groups());
    }

    // Keeps only known permissions, as {group: {action: "on"}}
    public static function clean($input){
        $out = [];
        foreach(static::groups() as $g => $actions){
            foreach($actions as $a){
                if(!empty($input[$g][$a])) $out[$g][$a] = 'on';
            }
        }
        return $out;
    }

    public static function role($user = null){
        $user = $user ?: Auth::user();
        return $user ? $user->permission : null;
    }

    public static function isSuper($user = null){
        return (bool) static::role($user)?->is_super;
    }

    public static function grants($user = null){
        if(static::isSuper($user)) return static::everything();
        $role = static::role($user);
        return $role ? (json_decode($role->permission, true) ?: []) : [];
    }

    public static function can($group, $action, $user = null){
        if(static::isSuper($user)) return true;
        return !empty(static::grants($user)[$group][$action]);
    }

    // Can this user give a role these permissions (nobody gives more than they have)?
    public static function canGrant(array $perm, $user = null){
        if(static::isSuper($user)) return true;
        $mine = static::grants($user);
        foreach($perm as $g => $actions){
            foreach($actions as $a => $on){
                if(empty($mine[$g][$a])) return false;
            }
        }
        return true;
    }

    // ERP / CRM pages: page id (sidebar, $erpPage) => permission group
    const PAGES = [
        'dashboard' => 'erpDashboard', 'inquiries' => 'erpInquiries', 'courses' => 'erpCourses', 'categories' => 'erpCategories',
        'students' => 'erpStudents', 'batches' => 'erpBatches', 'trainers' => 'erpTrainers', 'attendance' => 'erpAttendance',
        'fees' => 'erpFees', 'expenses' => 'erpExpenses', 'labs' => 'erpLabs', 'certificates' => 'erpCertificates',
        'certificate-template' => 'erpCertificateTemplate', 'registered-students' => 'studentAccounts', 'course-requests' => 'courseRequests',
        'reports' => 'erpReports', 'settings' => 'erpSettings', 'crm' => 'growthCrm', 'marketing-crm' => 'marketingCrm',
    ];

    // ERP record type (add / edit / delete forms) => permission group
    const TYPES = [
        'student' => 'erpStudents', 'batch' => 'erpBatches', 'trainer' => 'erpTrainers', 'attendance' => 'erpAttendance',
        'attendancebatch' => 'erpAttendance', 'payment' => 'erpFees', 'expense' => 'erpExpenses', 'lab' => 'erpLabs',
        'certificate' => 'erpCertificates', 'inquiry' => 'erpInquiries', 'course' => 'erpCourses', 'category' => 'erpCategories',
    ];

    public static function canPage($page, $user = null){
        $group = static::PAGES[$page] ?? null;
        if(!$group) return false;
        return static::can($group, in_array($group, ['studentAccounts', 'courseRequests']) ? 'list' : 'view', $user);
    }

    // First admin page this user may open (when the dashboard is not allowed)
    public static function home($user = null){
        foreach(array_keys(static::PAGES) as $page){
            if(static::canPage($page, $user)){
                return match($page){
                    'dashboard' => route('erp.dashboard'),
                    'registered-students' => route('admin.studentAccounts'),
                    'course-requests' => route('admin.courseRequests'),
                    'reports', 'settings' => route('erp.'.$page),
                    'certificate-template' => route('erp.certificate-template'),
                    'crm' => route('erp.crm'),
                    'marketing-crm' => route('erp.marketingCrm'),
                    default => route('erp.listing', $page),
                };
            }
        }
        if(static::can('adminUsers', 'list', $user) || static::can('adminRoles', 'list', $user)) return route('erp.access');
        return route('admin.myProfile');
    }

    // Permission a request in the ERP / CRM area needs: [group, action], or null when signed-in admins may open it
    public static function ruleFor($route){
        $name = $route->getName();
        $p = fn ($k) => $route->parameter($k);
        $type = fn () => static::TYPES[$p('type')] ?? null;
        $kindGroup = fn () => static::PAGES[$p('kind')] ?? (isset(\App\Support\ErpReports::LIST[$p('kind')]) ? 'erpReports' : null);
        $view = fn ($g) => $g ? [$g, 'view'] : null;
        return match($name){
            'erp.dashboard' => ['erpDashboard', 'view'],
            'erp.reports' => ['erpReports', 'view'],
            'erp.crm', 'erp.crm.app', 'erp.crm.session', 'erp.crm.state' => ['growthCrm', 'view'],
            'erp.crm.saveState' => ['growthCrm', 'edit'],
            'erp.crm.excel' => ['growthCrm', 'export'],
            'erp.crm.logout' => null,
            'erp.marketingCrm', 'erp.marketingCrm.app' => ['marketingCrm', 'view'],
            'erp.marketingCrm.saveState' => ['marketingCrm', 'edit'],
            'erp.settings' => ['erpSettings', 'view'],
            'erp.saveSettings' => ['erpSettings', 'edit'],
            'erp.resetData' => ['erpSettings', 'reset'],
            // unknown list / record type: the page itself answers "not found"
            'erp.export', 'erp.exportExcel', 'erp.print' => ($g = $kindGroup()) === 'erpReports' ? ['erpReports', 'export'] : ($g ? [$g, 'view'] : null),
            'erp.inquiryStatus' => ['erpInquiries', 'edit'],
            'erp.courseWebsite' => ['erpCourses', 'edit'],
            'erp.certificate-template' => ['erpCertificateTemplate', 'view'],
            'erp.saveCertificateTemplate', 'erp.resetCertificateTemplate' => ['erpCertificateTemplate', 'edit'],
            'erp.certificatePrint' => ['erpCertificates', 'view'],
            'erp.batchRemoveDay' => ['erpBatches', 'edit'],
            'erp.store' => ($g = $type()) ? [$g, 'create'] : null,
            'erp.update' => ($g = $type()) ? [$g, 'edit'] : null,
            'erp.destroy' => ($g = $type()) ? [$g, 'delete'] : null,
            'erp.listing' => $view(static::PAGES[$p('kind')] ?? null),
            'erp.access' => 'access-page',
            'erp.access.users.create', 'erp.access.users.store' => ['adminUsers', 'add'],
            'erp.access.users.edit', 'erp.access.users.update' => ['adminUsers', 'update'],
            'erp.access.users.delete' => ['adminUsers', 'delete'],
            'erp.access.roles.create', 'erp.access.roles.store' => ['adminRoles', 'add'],
            'erp.access.roles.edit', 'erp.access.roles.update' => ['adminRoles', 'update'],
            'erp.access.roles.delete' => ['adminRoles', 'delete'],
            default => false, // anything else in this area: Super Admin only
        };
    }

    public static function superRole(){
        return Permission::where('is_super', true)->first();
    }
}
