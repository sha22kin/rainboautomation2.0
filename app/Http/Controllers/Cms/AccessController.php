<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\User;
use App\Support\Access;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

// Settings & Access: admin users (add / edit / remove) and roles with their permissions (App\Support\Access).
// Super Admin users cannot be deleted, suspended or moved to another role; the Super Admin role cannot be changed.
class AccessController extends Controller
{
    public function index(){
        return view('cms.erp.access.index', static::lists());
    }

    // Admin users and roles (also shown on the Settings page)
    public static function lists(){
        return [
            'admins' => User::where('admin', true)->whereIn('status', [0, 1])->with('permission')->orderBy('id')->get(),
            'roles' => Permission::where('status', 'active')->withCount(['users' => fn ($q) => $q->where('admin', true)])->orderByDesc('is_super')->orderBy('id')->get(),
        ];
    }

    // ---- Admin users ----

    public function createUser(){
        $user = new User();
        $user->status = 1;
        return view('cms.erp.access.user', ['user' => $user, 'roles' => $this->assignableRoles()]);
    }

    public function storeUser(Request $r){
        $existing = User::where('email', $r->email)->first();
        $data = $r->validate([
            'name' => 'required|max:100',
            'email' => ['required', 'email', 'max:100', function ($a, $v, $fail) use ($existing) {
                if($existing && $existing->admin) $fail('This e-mail already belongs to an admin user.');
            }],
            'mobile' => ['nullable', 'max:20', Rule::unique('users', 'mobile')->ignore($existing?->id)],
            'role' => 'required|integer',
            'password' => ($existing ? 'nullable' : 'required').'|string|min:8|max:100|confirmed',
            'status' => 'nullable',
        ]);
        $role = $this->checkedRole($data['role']);

        // An e-mail of a website account (customer) is made admin; otherwise a new account is created
        $user = $existing ?: new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->mobile = $data['mobile'] ?? $user->mobile;
        if(!empty($data['password'])){
            $user->password = Hash::make($data['password']);
            $user->password_show = null;
        }
        $user->admin = true;
        $user->permission_id = $role->id;
        $user->status = $role->is_super || $r->boolean('status');
        $user->addedby_id = Auth::id();
        $user->addedby_at = Carbon::now();
        $user->save();

        return redirect()->route('erp.access')->with('toast', 'Admin user added');
    }

    public function editUser($id){
        $user = $this->admin($id);
        $this->mayManage($user);
        return view('cms.erp.access.user', ['user' => $user, 'roles' => $this->assignableRoles($user)]);
    }

    public function updateUser(Request $r, $id){
        $user = $this->admin($id);
        $this->mayManage($user);
        $data = $r->validate([
            'name' => 'required|max:100',
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile' => ['nullable', 'max:20', Rule::unique('users', 'mobile')->ignore($user->id)],
            'role' => 'nullable|integer',
            'password' => 'nullable|string|min:8|max:100|confirmed',
            'status' => 'nullable',
        ]);
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->mobile = $data['mobile'] ?? null;
        if(!empty($data['password'])){
            $user->password = Hash::make($data['password']);
            $user->password_show = null;
        }

        // A Super Admin keeps the Super Admin role and stays active; one's own role and status are not changed here
        if(!Access::isSuper($user) && $user->id !== Auth::id()){
            $role = $this->checkedRole($data['role'] ?? $user->permission_id);
            $user->permission_id = $role->id;
            $user->status = $role->is_super || $r->boolean('status');
        }
        $user->save();

        return redirect()->route('erp.access')->with('toast', 'Admin user updated');
    }

    // Removes admin access (the account itself stays, as in the website admin); never a Super Admin or oneself
    public function deleteUser($id){
        $user = $this->admin($id);
        if(Access::isSuper($user)){
            return back()->with('toast', 'A Super Admin cannot be deleted');
        }
        if($user->id === Auth::id()){
            return back()->with('toast', 'You cannot remove your own admin access');
        }
        $this->mayManage($user);
        $user->admin = false;
        $user->permission_id = null;
        $user->addedby_id = null;
        $user->addedby_at = null;
        $user->save();
        return redirect()->route('erp.access')->with('toast', 'Admin user removed');
    }

    private function admin($id){
        return User::where('admin', true)->whereIn('status', [0, 1])->findOrFail($id);
    }

    // Only a Super Admin manages a Super Admin; a role with more permissions than mine is not mine to manage
    private function mayManage(User $user){
        if($user->id === Auth::id() || Access::isSuper()) return;
        abort_if(Access::isSuper($user), 403, 'Only a Super Admin can change a Super Admin.');
        abort_unless(Access::canGrant(Access::grants($user)), 403, 'This user has permissions your role does not have.');
    }

    // Roles this admin may give: only a Super Admin gives Super Admin; nobody gives more than they have
    private function assignableRoles(?User $for = null){
        return Permission::where('status', 'active')->orderByDesc('is_super')->orderBy('id')->get()
            ->filter(fn ($role) => Access::isSuper() || (!$role->is_super && Access::canGrant(json_decode($role->permission, true) ?: [])))
            ->values();
    }

    private function checkedRole($id){
        $role = $this->assignableRoles()->firstWhere('id', (int) $id);
        abort_unless($role, 422, 'This role cannot be given by your role.');
        return $role;
    }

    // ---- Roles ----

    public function createRole(){
        return view('cms.erp.access.role', ['role' => new Permission(), 'grants' => []]);
    }

    public function storeRole(Request $r){
        $role = new Permission();
        $role->status = 'active';
        $role->addedby_id = Auth::id();
        return $this->saveRole($r, $role, 'Role created');
    }

    public function editRole($id){
        $role = Permission::where('status', 'active')->findOrFail($id);
        return view('cms.erp.access.role', ['role' => $role, 'grants' => $role->is_super ? Access::everything() : (json_decode($role->permission, true) ?: [])]);
    }

    public function updateRole(Request $r, $id){
        $role = Permission::where('status', 'active')->findOrFail($id);
        if($role->is_super){
            return back()->with('toast', 'The Super Admin role always has every permission and cannot be changed');
        }
        $role->editedby_id = Auth::id();
        return $this->saveRole($r, $role, 'Role updated');
    }

    private function saveRole(Request $r, Permission $role, $message){
        $r->validate([
            'name' => ['required', 'max:100', Rule::unique('permissions', 'name')->where('status', 'active')->ignore($role->id)],
            'permission' => 'nullable|array',
        ]);
        $perm = Access::clean($r->input('permission', []));
        if(!Access::canGrant($perm)){
            return back()->withInput()->withErrors(['permission' => 'Your role cannot give permissions it does not have.']);
        }
        abort_if($role->exists && !Access::isSuper() && !Access::canGrant(json_decode($role->permission, true) ?: []), 403, 'This role has permissions your role does not have.');
        $role->name = $r->name;
        $role->permission = json_encode($perm);
        $role->save();
        return redirect()->route('erp.access')->with('toast', $message);
    }

    public function deleteRole($id){
        $role = Permission::where('status', 'active')->findOrFail($id);
        if($role->is_super){
            return back()->with('toast', 'The Super Admin role cannot be deleted');
        }
        $users = User::where('admin', true)->where('permission_id', $role->id)->count();
        if($users){
            return back()->with('toast', 'This role is given to '.$users.' admin user(s). Give them another role first.');
        }
        abort_unless(Access::isSuper() || Access::canGrant(json_decode($role->permission, true) ?: []), 403);
        $role->delete();
        return redirect()->route('erp.access')->with('toast', 'Role deleted');
    }
}
