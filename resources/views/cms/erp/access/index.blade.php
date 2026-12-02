@extends('cms.layouts.app', ['erpPage' => 'settings', 'pageTitle' => 'Admin Users & Roles'])
@section('screen')
@include('cms.erp.partials.title', ['t' => 'Admin Users & Roles', 'description' => 'Super Admin, Admin, Moderator, Editor and your own roles — for the Training ERP, CRMs and the Website'])
@include('cms.erp.access.lists')
@endsection
