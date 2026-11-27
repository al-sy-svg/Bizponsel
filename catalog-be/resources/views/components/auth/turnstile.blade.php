{{--
    doc51 P2-8 — widget CAPTCHA Turnstile (opt-in).
    Hanya dirender bila MEMBER_CAPTCHA/TURNSTILE_ENABLED=true.
--}}
@if (config('member.captcha.enabled'))
    <div>
        <div class="cf-turnstile"
             data-sitekey="{{ config('member.captcha.site_key') }}"
             data-theme="light"></div>
        <x-auth.field-error name="cf-turnstile-response" id="turnstile-error" />
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    </div>
@endif
