<?php defined('ABSPATH') || exit; ?>
{{-- templates/public/proposal/proposal-error.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

@extends('public.layouts.public')

@section('title', $title ?? 'Error')

@section('bodyClass', 'tssg-public tssg-public-result')

@section('content')
    @include('public.partials.result-card', [
        'icon'      => '✗',
        'iconClass' => 'error',
        'heading'   => $heading,
        'message'   => $message,
    ])
@endsection
