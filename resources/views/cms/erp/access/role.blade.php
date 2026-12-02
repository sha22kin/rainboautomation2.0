@extends('cms.layouts.app', ['erpPage' => 'settings', 'pageTitle' => $role->exists ? 'Role: '.$role->name : 'New Role'])
@section('screen')
@php
    use App\Support\Access;
    $readonly = $role->is_super || ($role->exists && !Access::can('adminRoles', 'update'));
    $mine = Access::grants();
    $iAmSuper = Access::isSuper();
    $old = old('permission');
    $on = fn ($g, $a) => $old !== null ? !empty($old[$g][$a]) : !empty($grants[$g][$a]);
    $columns = collect(Access::catalog())->flatten(1)->map(fn ($x) => count($x[1]))->max();
@endphp
@include('cms.erp.partials.title', ['t' => $role->exists ? $role->name : 'New Role', 'description' => $role->is_super ? 'Every permission of the whole admin. This role cannot be changed or deleted.' : 'Choose what admins with this role may view, create, edit and delete', 'button' => '<a class="btn alt" href="'.route('erp.access').'#roles">← Back</a>'])
<form method="post" action="{{ $role->exists ? route('erp.access.roles.update', $role->id) : route('erp.access.roles.store') }}" id="roleForm">@csrf
<div class="panel access-form">
@if($errors->any())<div class="warning" style="margin:0 0 16px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="formgrid"><div class="field"><label>Role name *</label><input name="name" value="{{ old('name', $role->name) }}" required maxlength="100" @disabled($readonly) placeholder="e.g. Accountant, Admission Officer"></div>
<div class="field" style="justify-content:flex-end">@unless($readonly)<label class="access-check" style="justify-content:flex-end"><input type="checkbox" id="selectAll"> Select all</label>@endunless</div></div>
@unless($iAmSuper || $readonly)<div class="warning">You can only give permissions your own role has; the others are greyed out.</div>@endunless
</div>
@foreach(Access::catalog() as $section => $groups)
<div class="panel access-perms"><h2>{{ $section }}</h2>
<div class="tablewrap"><table><tbody>
@foreach($groups as $g => [$label, $actions])
<tr data-row><td class="access-row-name"><label class="access-check">@unless($readonly)<input type="checkbox" data-row-all>@endunless {{ $label }}</label></td>
<td><div class="access-actions">@foreach($actions as $a => $aLabel)@php $allowed = $iAmSuper || !empty($mine[$g][$a]); @endphp<label class="access-check {{ $allowed ? '' : 'off' }}"><input type="checkbox" name="permission[{{ $g }}][{{ $a }}]" value="on" data-perm @checked($role->is_super || $on($g, $a)) @disabled($readonly || !$allowed)> {{ $aLabel }}</label>@endforeach</div></td></tr>
@endforeach
</tbody></table></div></div>
@endforeach
@unless($readonly)<div class="access-save"><button class="btn">{{ $role->exists ? 'Save Role' : 'Create Role' }}</button><a class="btn alt" href="{{ route('erp.access') }}#roles">Cancel</a></div>@endunless
</form>
@push('css')
<style>
.access-form .field input{border:1px solid #dbe5f1;border-radius:10px;padding:11px 12px;background:#fff}
.access-form .field input:disabled{background:#f4f7fb}
.access-form .field label{font-weight:700;font-size:12px}
.access-perms h2{margin-bottom:12px}
.access-perms td{padding:11px 14px;border-bottom:1px solid #eef2f6;vertical-align:middle}
.access-perms tr:last-child td{border-bottom:0}
.access-row-name{width:280px;font-weight:700}
.access-actions{display:flex;flex-wrap:wrap;gap:8px 22px}
.access-check{display:inline-flex!important;align-items:center;gap:7px;font-size:13px;cursor:pointer}
.access-check input{width:16px;height:16px;accent-color:var(--blue);cursor:pointer}
.access-check.off{opacity:.45;cursor:not-allowed}
.access-actions .access-check{font-weight:500;color:#41536b}
.access-save{position:sticky;bottom:0;display:flex;gap:8px;padding:14px 0;background:linear-gradient(transparent,var(--bg,#f4f7fb) 30%)}
@media(max-width:700px){.access-row-name{width:auto;display:block}.access-perms td{display:block;border:0;padding:8px 12px}.access-perms tr{display:block;border-bottom:1px solid #eef2f6}}
</style>
@endpush
@push('js')
<script>
(function () {
    var form = document.getElementById('roleForm');
    var all = document.getElementById('selectAll');
    function boxes(scope) { return Array.prototype.slice.call(scope.querySelectorAll('input[data-perm]:not(:disabled)')); }
    function sync() {
        form.querySelectorAll('tr[data-row]').forEach(function (row) {
            var b = boxes(row), head = row.querySelector('[data-row-all]');
            if (!head) return;
            var n = b.filter(function (x) { return x.checked; }).length;
            head.checked = b.length > 0 && n === b.length;
            head.indeterminate = n > 0 && n < b.length;
            head.disabled = b.length === 0;
        });
        if (all) {
            var b = boxes(form), n = b.filter(function (x) { return x.checked; }).length;
            all.checked = b.length > 0 && n === b.length;
            all.indeterminate = n > 0 && n < b.length;
        }
    }
    form.addEventListener('change', function (e) {
        var t = e.target;
        if (t === all) boxes(form).forEach(function (x) { x.checked = all.checked; });
        else if (t.hasAttribute('data-row-all')) boxes(t.closest('tr')).forEach(function (x) { x.checked = t.checked; });
        else if (t.hasAttribute('data-perm') && t.checked && t.name.slice(-6) !== '[view]' && t.name.slice(-6) !== '[list]') {
            // create / edit / delete need the page itself: tick its View too
            var row = t.closest('tr'), v = row.querySelector('input[name$="[view]"],input[name$="[list]"]');
            if (v && !v.disabled) v.checked = true;
        }
        sync();
    });
    sync();
})();
</script>
@endpush
@endsection
