<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/verify-result.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('public.layouts.public')

@section('title', $title ?? 'Verification')

@section('bodyClass', 'tssg-public tssg-public-result')

@section('content')
    @include('public.partials.result-card', [
        'icon'      => $success ? '✓' : '✗',
        'iconClass' => $success ? 'success' : 'error',
        'heading'   => $heading,
        'message'   => $message,
    ])

    {{-- Someone who just confirmed an address is the most
         receptive audience for the next ask, and the panel is
         absent entirely when there is nothing to ask for. --}}
    @includeIf('public.partials.sms-consent-slot')
@endsection
