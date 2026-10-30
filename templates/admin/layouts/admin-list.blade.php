<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/admin-list.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    List page layout. Extends admin.blade.php.
    Fills the page-header with the list admin-header.
    Child list blades fill @section('content') directly.
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="list"
        :title="$pageTitle ?? ''"
        :add-new-options="$addNewOptions ?? []"
        :list-actions="$listActions ?? []"
        :header-action="$headerAction ?? null"
    />
@endsection
