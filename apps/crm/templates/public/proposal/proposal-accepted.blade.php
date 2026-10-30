<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/proposal-accepted.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('public.layouts.public')

@section('title', $title ?? 'Proposal Accepted')

@section('bodyClass', 'tssg-public tssg-public-result')

@section('content')
    @include('public.partials.result-card', [
        'icon'        => '✓',
        'iconClass'   => 'success',
        'heading'     => $heading,
        'message'     => $message,
        'actionUrl'   => $payUrl ?? '',
        'actionLabel' => $payLabel ?? '',
    ])
@endsection
