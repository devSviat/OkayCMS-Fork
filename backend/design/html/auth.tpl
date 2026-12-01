{$wrapper = '' scope=global}
<html lang="{if $btr->getLangLabel() == 'ua'}uk{else}{$btr->getLangLabel()|escape}{/if}">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <META HTTP-EQUIV="Pragma" CONTENT="no-cache">
    <META HTTP-EQUIV="Expires" CONTENT="-1">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{$btr->auth_title|escape}</title>

    {* Через {css}: nginx кешує backend/design назавжди, а скомпільований файл має нове ім'я з кожною зміною.
       Прямий <link> без версії лишав у браузері старий okay.css після деплою. *}
    {css file="okay.css" admin=true}
    {css file="grid.css" admin=true}
    <link rel="icon" href="design/images/favicon.png" type="image/x-icon">
    <script src="design/js/jquery/jquery.js?v=4.0.0"></script>
</head>
<body>
<div class="container d-table">
    <div class="d-100vh-va-middle">
        <div class="row">
            <div class="col-md-4 push-md-4">
                <div class="card-group">
                    <div class="card p-2">
                        <div class="auth_heading">
                            <img style="height: 50" src="{$rootUrl}/{$config->design_images}{$settings->site_logo}?v={$settings->site_logo_version}" alt="{$settings->site_name|escape}"/>
                            <div class="card-block text-xs-center">
                                <div class="card-block--version">{$btr->general_version|escape} {$config->version|escape}</div>
                            </div>
                        </div>
                        <div class="">
                            {*Форма авторизации*}
                            <form method="post">
                                <input type=hidden name="session_id" value="{$smarty.session.id}">
                                {if $recovery_mod}
                                    <h1 class="auth_heading heading-divider">{$btr->auth_form_login_recovery|escape}</h1>
                                    <p class="auth_heading_promo">{$btr->auth_form_login_recovery2|escape} {$smarty.server.HTTP_HOST|escape}</p>
                                    <input type="hidden" name="code" value="{$recovery_code|escape}">
                                    <div class="input-group mb-1">
                                        <span class="input-group-addon">
                                            {include file='svg_icon.tpl' svgId='pass_icon'}
                                        </span>
                                        <input type="password" name="new_password" value="" autocomplete="new-password" autofocus="" tabindex="1" minlength="{$password_min_length|escape}" class="form-control" placeholder="{$btr->auth_form_pass|escape}">
                                    </div>
                                    <div class="input-group mb-1">
                                        <span class="input-group-addon">
                                            {include file='svg_icon.tpl' svgId='pass_icon'}
                                        </span>
                                        <input type="password" name="new_password_check" value="" autocomplete="new-password" tabindex="2" class="form-control" placeholder="{$btr->auth_form_pass2|escape}">
                                    </div>
                                    {if $recovery_two_factor}
                                        {* З 2FA пароль з листа міняється лише разом із кодом (AuthAdmin) *}
                                        <input type="text" name="totp_code" value="" autocomplete="one-time-code" data-protonpass-ignore="true" inputmode="numeric" pattern="[0-9 ]*" class="form-control two_factor_code auth_2fa_code auth_2fa_app_only mb-1" placeholder="000000" aria-label="{$btr->auth_2fa_placeholder|escape}" maxlength="7">
                                        <details class="auth_2fa_recovery fn_2fa_recovery"{if $two_factor_recovery} open{/if}>
                                            <summary class="auth_2fa_switch"><span class="auth_2fa_switch__to_recovery">{$btr->auth_2fa_use_recovery|escape}</span><span class="auth_2fa_switch__to_app">{$btr->auth_2fa_use_app|escape}</span></summary>
                                            <p class="auth_2fa_hint">{$btr->auth_2fa_recovery_promo|escape}</p>
                                            <input type="text" name="recovery_code" value="" autocomplete="off" data-protonpass-ignore="true" autocapitalize="characters" spellcheck="false" class="form-control auth_2fa_recovery_code mb-1" placeholder="XXXX-XXXX-XXXX-XXXX" aria-label="{$btr->auth_2fa_recovery_placeholder|escape}" maxlength="24">
                                        </details>
                                    {/if}
                                    {if $error_message}
                                        <div class="mb-1 error_box" role="alert">
                                            {if $error_message == 'password_empty'}
                                                {$btr->auth_form_new_pass|escape}
                                            {elseif $error_message == 'password_short'}
                                                {$btr->manager_password_short|escape} {$password_min_length|escape}
                                            {elseif $error_message == 'password_mismatch'}
                                                {$btr->auth_form_pass_mismatch|escape}
                                            {elseif $error_message == 'code_limit'}
                                                {$btr->auth_2fa_limit|escape}
                                            {elseif $error_message == 'key_unavailable'}
                                                {$btr->auth_2fa_key_unavailable|escape}
                                            {elseif $error_message == 'code_wrong'}
                                                {if $two_factor_recovery}{$btr->auth_2fa_recovery_wrong|escape}{else}{$btr->auth_2fa_wrong|escape}{/if}
                                            {elseif $error_message == 'session_failed'}
                                                {$btr->auth_session_failed|escape}
                                            {/if}
                                        </div>
                                    {/if}
                                    <div class="auth_buttons">
                                        <button type="submit" value="login" class="auth_buttons__login btn btn_blue btn_big btn-block" tabindex="3">{$btr->auth_form_save_pass|escape}</button>
                                    </div>
                                {elseif $two_factor_step}
                                    {* Друга сходинка: пароль прийнято, мітки admin ще немає (ManagerTwoFactor) *}
                                    <h1 class="auth_heading heading-divider">{$btr->auth_2fa_title|escape}</h1>
                                    <p class="auth_heading_promo auth_2fa_app_only">{$btr->auth_2fa_promo|escape}</p>
                                    <p class="auth_2fa_account">{$btr->auth_2fa_account|escape} <b>{$two_factor_login|escape}</b></p>
                                    <input type="text" name="totp_code" value="" autocomplete="one-time-code" data-protonpass-ignore="true" inputmode="numeric" pattern="[0-9 ]*" autofocus="" tabindex="1" class="form-control two_factor_code auth_2fa_code auth_2fa_app_only mb-1" placeholder="000000" aria-label="{$btr->auth_2fa_placeholder|escape}" maxlength="7" {if $error_message}aria-invalid="true"{/if}>
                                    {if $error_message}
                                        <div class="mb-1 error_box" role="alert">
                                            {if $error_message == 'key_unavailable'}
                                                {$btr->auth_2fa_key_unavailable|escape}
                                            {else}
                                                {if $two_factor_recovery}{$btr->auth_2fa_recovery_wrong|escape}{else}{$btr->auth_2fa_wrong|escape}{/if}
                                            {/if}
                                        </div>
                                    {/if}
                                    <details class="auth_2fa_recovery fn_2fa_recovery"{if $two_factor_recovery} open{/if}>
                                        <summary class="auth_2fa_switch"><span class="auth_2fa_switch__to_recovery">{$btr->auth_2fa_use_recovery|escape}</span><span class="auth_2fa_switch__to_app">{$btr->auth_2fa_use_app|escape}</span></summary>
                                        <p class="auth_2fa_hint">{$btr->auth_2fa_recovery_promo|escape}</p>
                                        <input type="text" name="recovery_code" value="" autocomplete="off" data-protonpass-ignore="true" autocapitalize="characters" spellcheck="false" class="form-control auth_2fa_recovery_code mb-1" placeholder="XXXX-XXXX-XXXX-XXXX" aria-label="{$btr->auth_2fa_recovery_placeholder|escape}" maxlength="24">
                                    </details>
                                    <div class="auth_buttons">
                                        <button type="submit" value="login" class="auth_buttons__login btn btn_blue btn_big btn-block" tabindex="2">{$btr->auth_2fa_submit|escape}</button>
                                        {* Окрема форма: Enter у полі коду надсилає лише форму коду, а не скасовує вхід *}
                                        <button type="submit" form="fn_cancel_2fa" class="auth_2fa_back" tabindex="3">← {$btr->auth_2fa_back|escape}</button>
                                    </div>
                                {else}
                                    <h1 class="auth_heading heading-divider">{$btr->auth_form_login_admin|escape}</h1>
                                    <p class="auth_heading_promo">{$smarty.server.HTTP_HOST|escape}</p>

                                    <div class="input-group mb-1">
                                        <span class="input-group-addon">
                                            {include file='svg_icon.tpl' svgId='user_icon'}
                                        </span>
                                        <input name="login" value="{$login|escape}" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" class="form-control" autofocus="" tabindex="1" placeholder="{$btr->auth_form_login_placeholder|escape}">
                                    </div>
                                    <div class="input-group mb-1">
                                        <span class="input-group-addon">
                                            {include file='svg_icon.tpl' svgId='pass_icon'}
                                        </span>
                                        <input type="password" name="password" value="" autocomplete="current-password" tabindex="2" class="form-control" placeholder="{$btr->auth_form_pass|escape}">
                                    </div>
                                    {if $error_message}
                                    <div class="mb-1 error_box">
                                        {if $error_message == 'auth_wrong'}
                                        {$btr->auth_wrong|escape}
                                        {elseif $error_message == 'limit_try'}
                                        {$btr->auth_limit_try|escape}
                                        {elseif $error_message == 'code_limit'}
                                        {$btr->auth_2fa_limit|escape}
                                        {elseif $error_message == 'session_failed'}
                                        {$btr->auth_session_failed|escape}
                                        {/if}
                                    </div>
                                    {/if}
                                    <div class="auth_buttons">
                                        <a class="auth_buttons__recovery link px-0 mb-1 fn_recovery" href="">{$btr->auth_form_recovery|escape}</a>
                                        <button type="submit" value="login" class="auth_buttons__login btn btn_blue btn_big btn-block" tabindex="3">{$btr->auth_form_login|escape}</button>
                                    </div>
                                {/if}
                            </form>
                            {if $two_factor_step}
                                <form method="post" id="fn_cancel_2fa" hidden>
                                    <input type="hidden" name="session_id" value="{$smarty.session.id|escape}">
                                    <input type="hidden" name="cancel_2fa" value="1">
                                </form>
                            {/if}
                            <div class="col-xs-12 mt-1 p-h fn_recovery_wrap hidden px-0">
                                <div class="fn_error" style="display: none;margin-bottom:15px;color: #bf1e1e;font-weight: 600;font-size: 15px;"></div>
                                <div class="fn_success" style="display: none;margin-bottom:15px;color: #13bb13;font-weight: 600;font-size: 15px;">{$btr->auth_recovery_success|escape}</div>
                                <label class="fn_recovery_label heading-divider">{$btr->auth_recovery_label|escape}</label>
                                <div class="input-group mb-1">
                                    <span class="input-group-addon">
                                        {include file='svg_icon.tpl' svgId='email'}
                                    </span>
                                    <input type="email" class="form-control fn_email" value="" name="recovery_email" placeholder="E-mail">
                                </div>

                                <button type="button" value="recovery" class="btn btn_border_blue fn_ajax_recover">{$btr->auth_remind|escape}</button>
                            </div>
                            {* <div class="mt-2 hidden-lg-up">
                                <div class="card-block--version">OkayCMS v.{$config->version|escape}</div>
                            </div> *}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    {* Обидва поля в одній формі, а сервер бере код із застосунку першим: прихований режим очищується *}
    document.querySelectorAll('.fn_2fa_recovery').forEach(function (details) {
        details.addEventListener('toggle', function () {
            var form = details.closest('form');
            var app = form.querySelector('input[name="totp_code"]');
            var recovery = details.querySelector('input[name="recovery_code"]');
            (details.open ? app : recovery).value = '';
            (details.open ? recovery : app).focus();
        });
    });
    $(function () {
        $(document).on("click", ".fn_recovery", function (e) {
            e.preventDefault();
            $(".fn_recovery_wrap").toggleClass("hidden");
            return false;
        });
        $(document).on("click", ".fn_ajax_recover", function () {
            link = window.location.href;
            email = $(".fn_email").val();
            //$(this).attr('disabled',true);
            $.ajax( {
                url: link,
                data: {
                    ajax_recovery : true,
                    recovery_email : email
                },
                method : 'get',
                dataType: 'json',
                success: function(data) {
                    if (data.send){
                        $(".fn_error").hide();
                        $(".fn_success").show();
                        $(".fn_recovery_label").remove();
                        $(".fn_email").remove();
                    } else if (data.error) {
                        switch (data.error) {
                            case 'wrong_email':
                                $(".fn_error").text('{$btr->auth_recovery_email_invalid|escape:'javascript'}');
                                break;
                        }
                        $(".fn_error").show();
                        $(".fn_success").hide();
                    }
                }
            })
        });
    })
</script>
</body>
</html>
