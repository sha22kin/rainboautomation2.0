@extends('cms.layouts.app', ['erpPage' => 'settings', 'pageTitle' => $user->exists ? 'Edit Admin User' : 'Add Admin User'])
@section('screen')
@php
    use App\Support\Access;
    $isSuper = $user->exists && Access::isSuper($user);
    $self = $user->exists && $user->id === auth()->id();
    $locked = $isSuper || $self;
@endphp
@include('cms.erp.partials.title', ['t' => $user->exists ? 'Edit Admin User' : 'Add Admin User', 'description' => $user->exists ? $user->email : 'A new account, or an existing website account by its e-mail', 'button' => '<a class="btn alt" href="'.route('erp.access').'">← Back</a>'])
<div class="panel access-form">
@if($errors->any())<div class="warning" style="margin:0 0 16px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="post" action="{{ $user->exists ? route('erp.access.users.update', $user->id) : route('erp.access.users.store') }}" autocomplete="off">@csrf
<div class="formgrid">
<div class="field"><label>Full name *</label><input name="name" value="{{ old('name', $user->name) }}" required maxlength="100"></div>
<div class="field"><label>E-mail (sign in) *</label><input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="100" autocomplete="off"></div>
<div class="field"><label>Mobile</label><input name="mobile" value="{{ old('mobile', $user->mobile) }}" maxlength="20"></div>
<div class="field"><label>Role *</label>
@if($locked)
<input value="{{ $user->permission?->name ?? 'No role' }}" disabled><small class="muted">{{ $isSuper ? 'A Super Admin always stays Super Admin.' : 'You cannot change your own role.' }}</small>
@else
<select name="role" required><option value="">Select a role</option>@foreach($roles as $role)<option value="{{ $role->id }}" @selected((int) old('role', $user->permission_id) === $role->id)>{{ $role->name }}{{ $role->is_super ? ' (every permission)' : '' }}</option>@endforeach</select>
@endif
</div>
<div class="field"><label>{{ $user->exists ? 'New password' : 'Password *' }}</label><input type="password" name="password" minlength="8" maxlength="100" autocomplete="new-password" {{ $user->exists ? '' : 'required' }} placeholder="{{ $user->exists ? 'Leave empty to keep the current password' : 'At least 8 characters' }}"></div>
<div class="field"><label>Confirm password</label><input type="password" name="password_confirmation" minlength="8" maxlength="100" autocomplete="new-password"></div>
<div class="field full"><label class="access-check"><input type="checkbox" name="status" value="1" @checked(old('status', $user->status ?? 1)) @disabled($locked)> Active (can sign in)</label>@if($locked)<small class="muted">{{ $isSuper ? 'A Super Admin cannot be suspended.' : 'You cannot suspend yourself.' }}</small>@endif</div>
</div>
@unless($user->exists)<div class="warning">If this e-mail already has a website account, that account becomes an admin with the chosen role (the password may stay empty to keep its current one).</div>@endunless
<p style="margin-top:18px;display:flex;gap:8px"><button class="btn">{{ $user->exists ? 'Save Changes' : 'Add Admin User' }}</button><a class="btn alt" href="{{ route('erp.access') }}">Cancel</a></p>
</form></div>
@push('css')
<style>
.access-form .field input,.access-form .field select{border:1px solid #dbe5f1;border-radius:10px;padding:11px 12px;background:#fff}
.access-form .field input:disabled{background:#f4f7fb;color:#6c7a8c}
.access-form .field label{font-weight:700;font-size:12px}
.access-check{display:inline-flex!important;align-items:center;gap:8px;font-weight:700}
.access-check input{width:16px;height:16px}
</style>
@endpush
@endsection
