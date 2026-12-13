
<!-- Optional JavaScript -->
<!-- jQuery first, then Popper.js, then Bootstrap JS -->
<script src="{{ static_asset('admin/') }}/js/jquery.min.js"></script>
<script src="{{ static_asset('admin/') }}/js/bootstrap.bundle.min.js"></script>
<script src="{{ static_asset('admin/') }}/js/slick.min.js"></script>
<!-- Extra Plugin CSS -->
<script src="{{ static_asset('admin/') }}/js/login-slider.js"></script>
<script>
    !(function($) {
        "use strict";
        var showLabel = "{{ __('custom.show_password') }}";
        var hideLabel = "{{ __('custom.hide_password') }}";

        $(".password-toggle").on("click keydown", function (e) {
            if (e.type === "keydown" && e.which !== 13 && e.which !== 32) {
                return;
            }
            e.preventDefault();

            var $icon = $(this);
            var $field = $($icon.data("target"));
            if (!$field.length) {
                return;
            }

            var reveal = $field.attr("type") === "password";
            $field.attr("type", reveal ? "text" : "password");
            $icon.toggleClass("fa-eye", reveal)
                .toggleClass("fa-eye-slash", !reveal)
                .attr("aria-pressed", reveal ? "true" : "false")
                .attr("aria-label", reveal ? hideLabel : showLabel)
                .attr("title", reveal ? hideLabel : showLabel);
        });
    })(jQuery);
</script>
@if(\Config::get('app.demo_mode'))
    <script>
        !(function($) {
            "use strict";
            $(".btn-oneclick-login").on("click", function () {
                var type = $(this).attr('data-value');
                if(type == 'admin'){
                    $("#username").val("admin@app.com");
                    $("#password").val("12345678");
                    $('#loginForm').submit();
                }else{
                    $("#username").val("customer@app.com");
                    $("#password").val("12345678");
                    $('#loginForm').submit();
                }

            });
        })(jQuery);
    </script>
@endif
