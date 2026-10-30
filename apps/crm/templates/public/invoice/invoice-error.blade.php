<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/invoice/invoice-error.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('public.layouts.public')

@section('title', $title ?? 'Invoice Error')
@section('bodyClass', 'tssg-public tssg-public-result')

@section('content')
    @include('public.partials.result-card', [
        'icon'      => '!',
        'iconClass' => 'error',
        'heading'   => $heading ?? 'Something Went Wrong',
        'message'   => $message ?? 'Please contact us for assistance.',
    ])
@endsection
