<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/layouts/admin-edit.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}
{{--
    Edit page layout: extends admin.blade.php.

    Variables from AbstractEditController::render():
      $model          (AbstractModel)
      $modelClass     (string)        FQN of the model for JS
      $isDeleted      (bool)
      $deletedAgo     (string)        '' when not deleted
      $listUrl        (string|null)
      $headerActions  (array)
      $isLocked       (bool)          read-only state; set by the module's
                                      afterModelLoaded(), not by render()
      $backLabel      (string|null)   back link text when it leads somewhere
                                      other than the list (a service opened
                                      from a calendar day); set by the
                                      module's afterModelLoaded(). Null lets
                                      the header name the list
      $headerSubtitle (string)        the word under the title, where the
                                      model's class is not the word a
                                      person reads (a Correspondent is a
                                      Person); set by the module's
                                      afterModelLoaded(). Unset lets the
                                      header read it off the class
      $appPanels      (string[])      the sidebar panels each installed app
                                      adds to this page (sidebarPanels()),
                                      included after the page's own

    Optional sections:
      edit-hint   full-width hint rendered above the two columns,
                  so the main details and sidebar start level
      overlays    fixed-position UI (sticky bars, full-screen
                  modals) rendered as a sibling of #poststuff.
                  Anything position:fixed must live here: the
                  .is-locked and .is-deleted rules put opacity and
                  pointer-events on #post-body-content, and an
                  opacity below 1 creates a stacking context that
                  traps a child's z-index and dims it along with
                  the form it is meant to float above.
--}}

@extends('admin.layouts.admin')

@section('page-header')
    <x-tssg.admin-header
        page-type="edit"
        :model="$model ?? null"
        :list-url="$listUrl ?? null"
        :is-deleted="$isDeleted ?? false"
        :header-actions="$headerActions ?? []"
        :back-label="$backLabel ?? null"
        :subtitle="$headerSubtitle ?? ''"
    />
@endsection

@section('content')

    @if($isDeleted ?? false)
        @include('admin.partials.trash-banner', [
            'model'       => $model,
            'modelClass'  => $modelClass,
            'deletedAgo'  => $deletedAgo,
        ])
    @endif

    <div id="poststuff"
         class="{{ ($isDeleted ?? false) ? 'is-deleted' : '' }} {{ ($isLocked ?? false) ? 'is-locked' : '' }}">

        @yield('edit-hint')

        <div id="post-body" class="metabox-holder columns-2">
            <div id="post-body-content">

                @if(isset($model))
                    <input type="hidden" id="model-id" value="{{ $model->id }}">
                    <input type="hidden" id="model-class" value="{{ $modelClass }}">
                @endif

                @yield('main-content')

            </div>

            <div id="postbox-container-1" class="postbox-container">
                @yield('sidebar')

                @foreach($appPanels ?? [] as $appPanel)
                    @includeIf($appPanel)
                @endforeach
            </div>
        </div>
    </div>

    @yield('overlays')

    {{-- Mobile jump to the Actions panel. Fixed position, so it belongs
         beside the overlays rather than inside #poststuff. --}}
    <x-tssg.actions-pill />

@endsection
