@extends('admin.layouts.master')

@section('content')
    <div class="page-title-box">
        <div class="row align-items-center">
            <div class="col-sm-6">
                <h4 class="page-title">{{ __('custom.page_password_settings') }}</h4>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="#" class="ic-javascriptVoid">{{ __('custom.settings') }}</a>
                    </li>
                    <li class="breadcrumb-item active">{{ __('custom.page_password_settings') }}</li>
                </ol>
            </div>
        </div>
    </div>

    @if (!$hasPassword)
        <div class="alert alert-warning">
            {{ __('custom.page_password_not_set_notice') }}
        </div>
    @endif

    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title text-muted">{{ __('custom.protected_pages') }}</h5>

                    <form action="{{ route('admin.page-password-settings.update') }}" method="POST">
                        @csrf

                        <div class="form-group">
                            <label class="d-block">{{ __('custom.select_pages_to_protect') }}</label>
                            <div class="row ic-page-protection-list">
                                @foreach ($availablePages as $slug => $label)
                                    <div class="col-md-6">
                                        <div class="custom-control custom-checkbox mb-2">
                                            <input type="checkbox" class="custom-control-input" name="pages[]"
                                                value="{{ $slug }}" id="page_{{ $slug }}"
                                                {{ in_array($slug, $protectedPages) ? 'checked' : '' }}>
                                            <label class="custom-control-label"
                                                for="page_{{ $slug }}">{{ $label }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @error('pages')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>

                        <hr>

                        <div class="form-group">
                            <label for="session_timeout_seconds">
                                {{ __('custom.idle_timeout') }}:
                                <strong><span id="timeoutValue">{{ \App\Models\PageAccessSetting::timeoutLabel($timeout) }}</span></strong>
                            </label>
                            {{-- Held in seconds so the lock can be set as tight as half a minute. --}}
                            <input type="range" class="custom-range" id="session_timeout_seconds"
                                name="session_timeout_seconds"
                                min="{{ \App\Models\PageAccessSetting::MIN_TIMEOUT_SECONDS }}"
                                max="{{ \App\Models\PageAccessSetting::MAX_TIMEOUT_SECONDS }}"
                                step="{{ \App\Models\PageAccessSetting::TIMEOUT_STEP_SECONDS }}"
                                data-seconds-label="{{ __('custom.seconds') }}"
                                data-minute-label="{{ __('custom.minute') }}"
                                data-minutes-label="{{ __('custom.minutes') }}"
                                value="{{ $timeout }}">
                            <small class="form-text text-muted">{{ __('custom.idle_timeout_help') }}</small>
                            @error('session_timeout_seconds')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-primary">{{ __('custom.save') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title text-muted">
                        {{ $hasPassword ? __('custom.change_page_password') : __('custom.set_page_password') }}
                    </h5>

                    <form action="{{ route('admin.page-password-settings.password') }}" method="POST">
                        @csrf
                        @method('PUT')

                        @if ($hasPassword)
                            <div class="form-group">
                                <label for="current_password">{{ __('custom.current_page_password') }}</label>
                                <div class="ic-password-wrap">
                                    <input type="password"
                                        class="form-control @error('current_password') is-invalid @enderror"
                                        id="current_password" name="current_password" autocomplete="off">
                                    <i class="fa fa-eye-slash password-toggle" data-target="#current_password"
                                        role="button" tabindex="0" aria-pressed="false"
                                        aria-label="{{ __('custom.show_password') }}"
                                        title="{{ __('custom.show_password') }}"></i>
                                </div>
                                @error('current_password')
                                    <span class="invalid-feedback d-block">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif

                        <div class="form-group">
                            <label for="page_password">{{ __('custom.new_page_password') }}</label>
                            <div class="ic-password-wrap">
                                <input type="password" class="form-control @error('password') is-invalid @enderror"
                                    id="page_password" name="password" autocomplete="new-password">
                                <i class="fa fa-eye-slash password-toggle" data-target="#page_password"
                                    role="button" tabindex="0" aria-pressed="false"
                                    aria-label="{{ __('custom.show_password') }}"
                                    title="{{ __('custom.show_password') }}"></i>
                            </div>
                            @error('password')
                                <span class="invalid-feedback d-block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="page_password_confirmation">{{ __('custom.confirm_password') }}</label>
                            <div class="ic-password-wrap">
                                <input type="password" class="form-control" id="page_password_confirmation"
                                    name="password_confirmation" autocomplete="new-password">
                                <i class="fa fa-eye-slash password-toggle" data-target="#page_password_confirmation"
                                    role="button" tabindex="0" aria-pressed="false"
                                    aria-label="{{ __('custom.show_password') }}"
                                    title="{{ __('custom.show_password') }}"></i>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            {{ $hasPassword ? __('custom.change_page_password') : __('custom.set_page_password') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function ($) {
            "use strict";
            var $slider = $('#session_timeout_seconds');

            // Mirrors PageAccessSetting::timeoutLabel() so the label reads the
            // same while dragging as it does after a save.
            function timeoutLabel(seconds) {
                if (seconds < 60) {
                    return seconds + ' ' + $slider.data('seconds-label');
                }

                var minutes = seconds / 60;
                minutes = minutes % 1 === 0 ? minutes : Math.round(minutes * 10) / 10;

                return minutes + ' ' + $slider.data(minutes === 1 ? 'minute-label' : 'minutes-label');
            }

            $slider.on('input change', function () {
                $('#timeoutValue').text(timeoutLabel(parseInt(this.value, 10)));
            });
        })(jQuery);
    </script>
@endpush
