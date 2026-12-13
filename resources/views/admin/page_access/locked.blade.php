@extends('admin.layouts.master')

@section('content')
    <div class="row justify-content-center mt-5">
        <div class="col-md-6">
            <div class="card text-center">
                <div class="card-body py-5">
                    <i class="mdi mdi-lock-outline" style="font-size: 48px; color: var(--primary-color, #28aaa9);"></i>
                    <h4 class="mt-3">{{ __('custom.page_locked') }}</h4>
                    <button type="button" class="btn btn-primary mt-2" id="pageUnlockTrigger">
                        {{ __('custom.unlock') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function ($) {
            "use strict";

            var slug = @json($pageSlug);

            function prompt() {
                if (window.openPagePasswordModal) {
                    window.openPagePasswordModal(slug);
                }
            }

            $('#pageUnlockTrigger').on('click', prompt);
            $(prompt);
        })(jQuery);
    </script>
@endpush
