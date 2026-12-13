{{-- Reusable page password prompt. Included once per layout; opened either by
     the locked screen or by any AJAX call that comes back 423 page_locked. --}}
<style>
    /* Show/hide affordance for any admin password field. */
    .ic-password-wrap {
        position: relative;
    }

    .ic-password-wrap .form-control {
        padding-right: 40px;
    }

    .ic-password-wrap .password-toggle {
        position: absolute;
        right: 13px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
        color: #a1a1a1;
        z-index: 2;
    }

    .ic-password-wrap .password-toggle:hover,
    .ic-password-wrap .password-toggle:focus {
        color: var(--primary-color, #28aaa9);
        outline: none;
    }
</style>

<div class="modal fade" id="pagePasswordModal" tabindex="-1" role="dialog"
    aria-labelledby="pagePasswordModalLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pagePasswordModalLabel">
                    <i class="mdi mdi-lock-outline"></i> {{ __('custom.page_locked') }}
                </h5>
            </div>

            <form id="pagePasswordForm" autocomplete="off">
                <div class="modal-body">
                    <input type="hidden" id="pagePasswordSlug" name="page_slug" value="">

                    <div class="form-group mb-0">
                        <label for="pagePasswordInput">{{ __('custom.password') }}</label>
                        <div class="ic-password-wrap">
                            <input type="password" class="form-control" id="pagePasswordInput" name="password"
                                autocomplete="off" required>
                            <i class="fa fa-eye-slash password-toggle" data-target="#pagePasswordInput"
                                role="button" tabindex="0" aria-pressed="false"
                                aria-label="{{ __('custom.show_password') }}"
                                title="{{ __('custom.show_password') }}"></i>
                        </div>
                    </div>

                    <div class="alert alert-danger mt-3 d-none" id="pagePasswordError"></div>
                </div>

                <div class="modal-footer">
                    <a href="{{ route('admin.dashboard') }}"
                        class="btn btn-secondary">{{ __('custom.back_to_dashboard') }}</a>
                    <button type="submit" class="btn btn-primary" id="pagePasswordSubmit">
                        {{ __('custom.unlock') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('script')
<script>
    (function ($) {
        "use strict";

        var $modal = $('#pagePasswordModal');
        var unlockUrl = '{{ route('admin.page-access.unlock') }}';
        var token = $('meta[name="csrf-token"]').attr('content');
        var showLabel = "{{ __('custom.show_password') }}";
        var hideLabel = "{{ __('custom.hide_password') }}";

        function resetToggle($icon) {
            $icon.removeClass('fa-eye').addClass('fa-eye-slash')
                .attr('aria-pressed', 'false')
                .attr('aria-label', showLabel)
                .attr('title', showLabel);
        }

        // Delegated so every `.ic-password-wrap` on any admin page gets the
        // show/hide behaviour without repeating the script.
        $(document).on('click keydown', '.password-toggle', function (e) {
            if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) {
                return;
            }
            e.preventDefault();

            var $icon = $(this);
            var $field = $($icon.data('target'));
            if (!$field.length) {
                return;
            }

            var reveal = $field.attr('type') === 'password';
            $field.attr('type', reveal ? 'text' : 'password');
            $icon.toggleClass('fa-eye', reveal)
                .toggleClass('fa-eye-slash', !reveal)
                .attr('aria-pressed', reveal ? 'true' : 'false')
                .attr('aria-label', reveal ? hideLabel : showLabel)
                .attr('title', reveal ? hideLabel : showLabel);
        });

        window.openPagePasswordModal = function (slug) {
            $('#pagePasswordSlug').val(slug || '');
            $('#pagePasswordError').addClass('d-none').text('');
            $('#pagePasswordInput').val('').attr('type', 'password');
            resetToggle($('#pagePasswordModal .password-toggle'));
            $modal.modal('show');
        };

        $modal.on('shown.bs.modal', function () {
            $('#pagePasswordInput').trigger('focus');
        });

        $('#pagePasswordForm').on('submit', function (e) {
            e.preventDefault();

            var $submit = $('#pagePasswordSubmit');
            var $error = $('#pagePasswordError');

            $submit.prop('disabled', true);
            $error.addClass('d-none').text('');

            $.ajax({
                url: unlockUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    _token: token,
                    page_slug: $('#pagePasswordSlug').val(),
                    password: $('#pagePasswordInput').val()
                }
            }).done(function () {
                // Reload so the now-unlocked page renders normally.
                window.location.reload();
            }).fail(function (xhr) {
                var message = '{{ __('custom.page_password_incorrect') }}';
                if (xhr.responseJSON) {
                    if (xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    } else if (xhr.responseJSON.errors) {
                        message = Object.values(xhr.responseJSON.errors)[0][0];
                    }
                }
                $error.removeClass('d-none').text(message);
                $('#pagePasswordInput').val('').trigger('focus');
                $submit.prop('disabled', false);
            });
        });

        // Any AJAX on the page that hits the lock (DataTables, form posts) pops
        // the same modal instead of failing silently.
        $(document).ajaxError(function (event, xhr) {
            if (xhr.status === 423 && xhr.responseJSON && xhr.responseJSON.page_locked) {
                window.openPagePasswordModal(xhr.responseJSON.page_slug);
            }
        });
    })(jQuery);
</script>
@endpush
