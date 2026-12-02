{{-- Admin users and roles (Settings & Access). $admins, $roles from AccessController::lists() --}}
@php
    use App\Support\Access;
    $me = auth()->user();
    $iAmSuper = Access::isSuper();
    $totalActions = collect(Access::groups())->flatten()->count();
    $lock = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
    $editIcon = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';
    $deleteIcon = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg>';
@endphp
@if(Access::can('adminUsers', 'list'))
<div class="panel" id="admin-users"><div class="toolbar"><div><h2>Admin Users ({{ $admins->count() }})</h2><div class="muted" style="font-size:12px">Who can sign in to this admin panel, and with which role</div></div>@if(Access::can('adminUsers', 'add'))<a class="btn" href="{{ route('erp.access.users.create') }}">+ Add Admin User</a>@endif</div>
<div class="tablewrap"><table class="access-table"><thead><tr><th>User</th><th>Mobile</th><th>Role</th><th>Status</th><th>Added</th><th>Action</th></tr></thead><tbody>
@forelse($admins as $u)
@php
    $super = (bool) $u->permission?->is_super;
    $self = $u->id === $me->id;
    $canEdit = $self || (Access::can('adminUsers', 'update') && ($iAmSuper || !$super));
    $canDelete = !$super && !$self && Access::can('adminUsers', 'delete') && ($iAmSuper || Access::canGrant(Access::grants($u)));
@endphp
<tr><td><div class="access-user"><span class="access-avatar {{ $super ? 'super' : '' }}">{{ mb_strtoupper(mb_substr($u->name ?: $u->email, 0, 1)) }}</span><span><b>{{ $u->name }}</b>@if($self) <span class="muted">(you)</span>@endif<small>{{ $u->email }}</small></span></div></td>
<td>{{ $u->mobile ?: '—' }}</td>
<td>@if($super)<span class="pill access-super">{!! $lock !!} Super Admin</span>@elseif($u->permission)<span class="pill">{{ $u->permission->name }}</span>@else<span class="pill red">No role</span>@endif</td>
<td>@if($u->status)<span class="pill green">Active</span>@else<span class="pill red">Suspended</span>@endif</td>
<td>{{ $u->addedby_at ? \Carbon\Carbon::parse($u->addedby_at)->format('d M Y') : '—' }}</td>
<td><div class="rowactions">@if($canEdit)<a class="btn small iconbtn alt" href="{{ route('erp.access.users.edit', $u->id) }}" title="Edit" aria-label="Edit">{!! $editIcon !!}</a>@endif
@if($canDelete)<form method="post" action="{{ route('erp.access.users.delete', $u->id) }}" onsubmit="return confirm('Remove admin access of {{ e(addslashes($u->name)) }}? The account stays, but it cannot open the admin panel any more.')">@csrf<button class="btn small iconbtn danger" title="Remove admin access" aria-label="Remove admin access">{!! $deleteIcon !!}</button></form>
@elseif($super)<span class="access-protected" title="A Super Admin cannot be deleted">{!! $lock !!} Protected</span>@endif</div></td></tr>
@empty
<tr><td colspan="6" class="empty">No admin users</td></tr>
@endforelse
</tbody></table></div></div>
@endif

@if(Access::can('adminRoles', 'list'))
<div class="panel" id="roles"><div class="toolbar"><div><h2>Roles &amp; Permissions ({{ $roles->count() }})</h2><div class="muted" style="font-size:12px">A role decides which pages an admin sees and what they may view, create, edit or delete — Training ERP, CRMs and Website</div></div>@if(Access::can('adminRoles', 'add'))<a class="btn" href="{{ route('erp.access.roles.create') }}">+ New Role</a>@endif</div>
<div class="tablewrap"><table class="access-table"><thead><tr><th>Role</th><th>Admin users</th><th>Permissions</th><th>Action</th></tr></thead><tbody>
@foreach($roles as $role)
@php
    $grants = $role->is_super ? Access::everything() : Access::clean(json_decode($role->permission, true) ?: []);
    $count = collect($grants)->flatten()->count();
    $mineOk = $iAmSuper || Access::canGrant($grants);
@endphp
<tr><td>@if($role->is_super)<span class="pill access-super">{!! $lock !!} {{ $role->name }}</span>@else<b>{{ $role->name }}</b>@endif</td>
<td>{{ $role->users_count }}</td>
<td><div class="access-meter"><span style="width:{{ $totalActions ? round($count / $totalActions * 100) : 0 }}%"></span></div><small class="muted">{{ $role->is_super ? 'Every permission' : $count.' of '.$totalActions }}</small></td>
<td><div class="rowactions">@if($role->is_super || !Access::can('adminRoles', 'update') || !$mineOk)<a class="btn small alt" href="{{ route('erp.access.roles.edit', $role->id) }}" @if(!Access::can('adminRoles', 'update')) onclick="return false" style="opacity:.5;pointer-events:none" @endif>View</a>@else<a class="btn small iconbtn alt" href="{{ route('erp.access.roles.edit', $role->id) }}" title="Edit" aria-label="Edit">{!! $editIcon !!}</a>@endif
@if(!$role->is_super && Access::can('adminRoles', 'delete') && $mineOk)<form method="post" action="{{ route('erp.access.roles.delete', $role->id) }}" onsubmit="return confirm('Delete the role {{ e(addslashes($role->name)) }}?')">@csrf<button class="btn small iconbtn danger" title="Delete" aria-label="Delete" @if($role->users_count) disabled title="Given to {{ $role->users_count }} admin user(s)" @endif>{!! $deleteIcon !!}</button></form>@elseif($role->is_super)<span class="access-protected" title="The Super Admin role cannot be changed or deleted">{!! $lock !!} Protected</span>@endif</div></td></tr>
@endforeach
</tbody></table></div></div>
@endif
@once
@push('css')
<style>
.access-table td{vertical-align:middle}
.access-user{display:flex;align-items:center;gap:10px}
.access-user b{display:block}
.access-user small{display:block;color:var(--muted);font-size:11px}
.access-avatar{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;background:#eaf2ff;color:#2a6fb8;font-weight:800;flex:none}
.access-avatar.super{background:#fff3df;color:#a56b1e}
.pill.access-super{background:#fff3df;color:#a56b1e;display:inline-flex;align-items:center;gap:5px}
.access-protected{display:inline-flex;align-items:center;gap:4px;font-size:11px;color:#a56b1e;font-weight:700}
.access-meter{height:6px;border-radius:9px;background:#eef2f7;width:120px;overflow:hidden;margin-bottom:4px}
.access-meter span{display:block;height:100%;background:var(--blue)}
.rowactions{display:flex;gap:6px;align-items:center}
.rowactions form{margin:0}
</style>
@endpush
@endonce
