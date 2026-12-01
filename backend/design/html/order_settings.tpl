{* Title *}
{$meta_title=$btr->order_settings_labels scope=global}

{*Назва сторінки*}
<div class="row">
    <div class="col-lg-12 col-md-12">
        <div class="heading_page">{$btr->order_settings_orders|escape}</div>
    </div>
</div>

{if $message_error}
    <div class="row">
        <div class="col-lg-12 col-md-12 col-sm-12">
            <div class="alert alert--center alert--icon alert--error">
                <div class="alert__content">
                    <div class="alert__title">
                        {$message_error|escape}
                </div>
            </div>
        </div>
    </div>
{/if}

<div class="row">
    {*Блок статусів замовлень*}
    <div class="col-lg-7 col-md-12 pr-0">
        <div class="boxed fn_toggle_wrap">
            <div class="heading_box">
                {$btr->order_settings_statuses|escape}
                <i class="fn_tooltips hint-bottom-middle-t-white-s-small-mobile hint-anim" data-hint="{$btr->tooltip_order_settings_statuses|escape}" tabindex="0" role="img" aria-label="{$btr->tooltip_order_settings_statuses|escape}">
                    {include file='svg_icon.tpl' svgId='icon_tooltips'}
                </i>
                <div class="box_btn_heading ml-1">
                    <button type="button" class="btn btn_mini btn-secondary btn_openSans fn_add_status ">
                        {include file='svg_icon.tpl' svgId='plus'}
                        <span>{$btr->order_settings_add_status|escape}</span>
                    </button>
                </div>

                {get_design_block block="order_settings_statuses_head"}

                <div class="toggle_arrow_wrap fn_toggle_card text-primary">
                    <a class="btn-minimize" href="javascript:;" ><span class="fn_icon_arrow">{include file='svg_icon.tpl' svgId='chevron_down'}</span></a>
                </div>
            </div>
            <div class="toggle_body_wrap on fn_card">
                <form class="fn_form_list" method="post">
                    <input type="hidden" value="status" name="status">
                    <input type="hidden" name="session_id" value="{$smarty.session.id}">
                    <div class="okay_list">
                        {*Шапка таблиці*}
                        <div class="okay_list_head">
                            <div class="okay_list_boding okay_list_drag"></div>
                            <div class="okay_list_heading okay_list_order_stg_sts_name">{$btr->general_name|escape}</div>
                            <div class="okay_list_heading okay_list_order_stg_sts_status2">{$btr->general_select_action|escape}</div>
                            <div class="okay_list_heading okay_list_order_stg_sts_label">{$btr->order_settings_colour|escape}</div>
                            <div class="okay_list_heading okay_list_close"></div>
                        </div>
                        <div class="fn_status_list fn_sort_list okay_list_body sortable">
                            {if $orders_statuses}
                                {foreach $orders_statuses as $order_status}
                                    <div class="fn_row okay_list_body_item">
                                        <div class="okay_list_row fn_sort_item">
                                            <input type="hidden" name="positions[{$order_status->id}]" value="{$order_status->position|escape}">
                                            <input type="hidden" name="statuses[id][]" value="{$order_status->id}">

                                            <div class="okay_list_boding okay_list_drag move_zone">
                                                {include file='svg_icon.tpl' svgId='drag_vertical'}
                                            </div>
                                            <div class="okay_list_boding okay_list_check hidden">
                                                <input class="hidden_check" type="checkbox" id="id_or_{$order_status->id}" name="check[]" value="{$order_status->id}"/>
                                                <label class="okay_ckeckbox" for="id_or_{$order_status->id}"></label>
                                            </div>

                                            <div class="okay_list_boding okay_list_order_stg_sts_name">
                                                <input type="text" class="form-control" name="statuses[name][]" value="{$order_status->name|escape}">
                                                {if $is_mobile == true}
                                                <div class="hidden-sm-up mt-q">
                                                    <select name="statuses[is_close][]" class="selectpicker form-control col-xs-12 px-0">
                                                        <option value="1" {if $order_status->is_close == 1}selected=""{/if} >{$btr->order_write_off|escape}: {$btr->order_yes|escape}</option>
                                                        <option value="0" {if $order_status->is_close == 0}selected=""{/if} >{$btr->order_write_off|escape}: {$btr->order_no|escape}</option>
                                                    </select>
                                                </div>
                                                {/if}
                                            </div>
                                            {if $is_mobile == false || $is_tablet == true}
                                            <div class="okay_list_boding okay_list_order_stg_sts_status2">
                                                <select name="statuses[is_close][]" class="selectpicker form-control col-xs-12 px-0">
                                                    <option value="1" {if $order_status->is_close == 1}selected=""{/if} >{$btr->order_settings_reduse_products|escape}</option>
                                                    <option value="0" {if $order_status->is_close == 0}selected=""{/if} >{$btr->order_settings_not_reduse_products|escape}</option>
                                                </select>
                                            </div>
                                            {/if}
                                            <div class="okay_list_boding okay_list_order_stg_sts_label">
                                                <input  name="statuses[color][]" value="{$order_status->color|escape}" class="hidden">
                                                <span data-hint="#{$order_status->color|escape}" class="label_color_hint hint-bottom-middle-t-info-s-small-mobile hint-anim">
                                                    <input type="color" class="fn_color label_color_item" value="#{$order_status->color|escape}" aria-label="{$btr->order_settings_select_colour|escape}">
                                                </span>
                                            </div>
                                            <div class="okay_list_boding okay_list_close">
                                                {if count($orders_statuses) > 1}
                                                    {*delete*}
                                                    <button data-hint="{$btr->order_settings_delete_status|escape}" type="button" class="btn_close fn_remove hint-bottom-right-t-info-s-small-mobile  hint-anim" data-toggle="modal" data-target="#fn_action_modal" onclick="success_action($(this));">
                                                        {include file='svg_icon.tpl' svgId='trash'}
                                                    </button>
                                                {/if}
                                            </div>
                                        </div>
                                        {$block = {get_design_block block="order_settings_status_item"}}
                                        {if !empty($block)}
                                            <div class="okay_list_row">
                                                {$block}
                                            </div>
                                        {/if}
                                    </div>
                                {/foreach}
                            {/if}

                            <div class="fn_row fn_new_status fn_sort_item okay_list_body">
                                <div class="fn_row okay_list_body_item">
                                    <div class="okay_list_row fn_sort_item">
                                        <div class="okay_list_boding okay_list_drag"></div>
                                        <div class="okay_list_boding okay_list_order_stg_sts_name">
                                            <input type="hidden" name="statuses[id][]" value="">
                                            <input type="text" class="form-control" name="statuses[name][]" value="">
                                            {if $is_mobile == true}
                                                <div class="hidden-sm-up mt-q">
                                                    <select name="statuses[is_close][]" class="selectpicker form-control col-xs-12 px-0">
                                                        <option value="1">{$btr->order_yes|escape}</option>
                                                        <option value="0">{$btr->order_no|escape}</option>
                                                    </select>
                                                </div>
                                            {/if}
                                        </div>
                                        {if $is_mobile == false || $is_tablet == true}
                                            <div class="okay_list_boding okay_list_order_stg_sts_status2">
                                                <select name="statuses[is_close][]" class="selectpicker form-control">
                                                    <option value="1">{$btr->order_settings_reduse_products|escape}</option>
                                                    <option value="0">{$btr->order_settings_not_reduse_products|escape}</option>
                                                </select>
                                            </div>
                                        {/if}
                                        <div class="okay_list_boding okay_list_order_stg_sts_label">
                                            <input name="statuses[color][]" value="" class="hidden">
                                            <span data-hint="{$btr->order_settings_select_colour|escape}" class="label_color_hint hint-bottom-middle-t-info-s-small-mobile hint-anim">
                                                <input type="color" class="fn_color label_color_item" aria-label="{$btr->order_settings_select_colour|escape}">
                                            </span>
                                        </div>
                                        <div class="okay_list_boding okay_list_close">
                                            {*delete*}
                                            <button data-hint="{$btr->order_settings_delete_status|escape}" type="button" class="btn_close fn_light_remove hint-bottom-right-t-info-s-small-mobile  hint-anim">
                                                {include file='svg_icon.tpl' svgId='trash'}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {*Блок масових дій*}
                        <div class="okay_list_footer">
                            <div class="okay_list_foot_left"></div>
                            <button type="submit" value="labels" class="btn btn_small btn_blue">
                                {include file='svg_icon.tpl' svgId='checked'}
                                <span>{$btr->general_apply|escape}</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {*Блок міток замовлень*}
    <div class="col-lg-5 col-md-12 hidden-md-down">
        <div class="boxed fn_toggle_wrap">
            <div class="heading_box">
                {$btr->order_settings_labels|escape}
                <div class="box_btn_heading ml-1">
                    <button type="button" class="btn btn_mini btn-secondary btn_openSans fn_add_Label ">
                        {include file='svg_icon.tpl' svgId='plus'}
                        <span>{$btr->order_settings_add_label|escape}</span>
                    </button>
                </div>

                {get_design_block block="order_settings_labels_head"}

                <div class="toggle_arrow_wrap fn_toggle_card text-primary">
                    <a class="btn-minimize" href="javascript:;" ><span class="fn_icon_arrow">{include file='svg_icon.tpl' svgId='chevron_down'}</span></a>
                </div>
            </div>
            <div class="toggle_body_wrap on fn_card">
                <form class="fn_form_list" method="post">
                    <input type="hidden" value="labels" name="labels">
                    <input type="hidden" name="session_id" value="{$smarty.session.id}">

                    <div class="okay_list">
                        {*Шапка таблиці*}
                        <div class="okay_list_head">
                            <div class="okay_list_heading okay_list_order_stg_lbl_name">{$btr->general_name|escape}</div>
                            <div class="okay_list_heading okay_list_order_stg_sts_label">{$btr->order_settings_colour|escape}</div>
                            <div class="okay_list_heading okay_list_close"></div>
                        </div>
                        <div class="fn_labels_list okay_list_body sortable fn_sort_list">

                            {foreach $labels as $label}
                                <div class="fn_row okay_list_body_item">
                                    <div class="okay_list_row fn_sort_item">
                                        <input type="hidden" name="positions[{$label->id}]" value="{$label->position|escape}">
                                        <input type="hidden" name="labels[id][]" value="{$label->id}">

                                        <div class="cokay_list_boding okay_list_check hidden">
                                            <input class="hidden_check" type="checkbox" id="id_{$label->id}" name="check[]" value="{$label->id}"/>
                                            <label class="okay_ckeckbox" for="id_{$label->id}"></label>
                                        </div>

                                        <div class="okay_list_boding okay_list_order_stg_lbl_name">
                                            <input type="text" class="form-control" name="labels[name][]" value="{$label->name|escape}">
                                        </div>

                                        <div class="okay_list_boding okay_list_order_stg_sts_label">
                                            <input  name="labels[color][]" value="{$label->color|escape}" class="hidden">
                                            <span data-hint="#{$label->color|escape}" class="label_color_hint hint-bottom-middle-t-info-s-small-mobile hint-anim">
                                                <input type="color" class="fn_color label_color_item" value="#{$label->color|escape}" aria-label="{$btr->order_settings_select_colour|escape}">
                                            </span>
                                        </div>

                                        <div class="okay_list_boding okay_list_close">
                                            {*delete*}
                                            <button data-hint="{$btr->general_delete|escape}" type="button" class="btn_close fn_remove hint-bottom-right-t-info-s-small-mobile  hint-anim" data-toggle="modal" data-target="#fn_action_modal" onclick="success_action($(this));">
                                                {include file='svg_icon.tpl' svgId='trash'}
                                            </button>
                                        </div>
                                    </div>
                                    {$block = {get_design_block block="order_settings_label_item"}}
                                    {if !empty($block)}
                                        <div class="okay_list_row">
                                            {$block}
                                        </div>
                                    {/if}
                                </div>
                            {/foreach}
                            <div class="fn_row fn_new_label fn_sort_item okay_list_body_item">
                                <div class="okay_list_row fn_sort_item">
                                    <input type="hidden" name="labels[id][]" value="">
                                    <div class="okay_list_boding okay_list_order_stg_lbl_name">
                                        <input type="text" class="form-control" name="labels[name][]" value="">
                                    </div>
                                    <div class="okay_list_boding okay_list_order_stg_sts_label">
                                        <input name="labels[color][]" value="" class="hidden">
                                        <span data-hint="{$btr->order_settings_select_colour|escape}" class="label_color_hint hint-bottom-middle-t-info-s-small-mobile hint-anim">
                                            <input type="color" class="fn_color label_color_item" aria-label="{$btr->order_settings_select_colour|escape}">
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {*Блок масових дій*}
                        <div class="okay_list_footer ">
                            <div class="okay_list_foot_left">
                                <div class="okay_list_heading okay_list_check hidden">
                                    <input class="hidden_check fn_check_all" type="checkbox" id="check_all_4" name="" value=""/>
                                    <label class="okay_ckeckbox" for="check_all_4"></label>
                                </div>
                            </div>
                            <button type="submit" value="labels" class="btn btn_small btn_blue">
                                {include file='svg_icon.tpl' svgId='checked'}
                                <span>{$btr->general_apply|escape}</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{$block = {get_design_block block="order_settings_custom_block"}}
{if !empty($block)}
    <div class="custom_block fn_toggle_wrap">
        {$block}
    </div>
{/if}

{* On document load *}
{literal}
<script>
    $(function() {
        var new_label = $(".fn_new_label").clone(true);
        $(".fn_new_label").remove();

        var new_status = $(".fn_new_status").clone(true);
        $(".fn_new_status").remove();

        $(document).on("click", ".fn_add_Label", function () {
           clone_label = new_label.clone(true);
           clone_label_classes = clone_label.addClass("fn_ancor_label");
           $(".fn_labels_list").append(clone_label);

           setTimeout(function () {
            setChanges2();
            }, 100);

            function setChanges2() {
                $(clone_label_classes).each(function () {
                    $('html, body').animate({
                        scrollTop: clone_label_classes.offset().top - 70
                    }, 2000);
                });
            }
        });

        $(document).on("click", ".fn_add_status", function () {
            clone_status = new_status.clone(true);
            clone_status_classes = clone_status.addClass("fn_ancor_status");
            clone_status.find("select").selectpicker();
            $(".fn_status_list").append(clone_status);

            setTimeout(function () {
            setChanges();
            }, 100);

            function setChanges() {
                $(clone_status_classes).each(function () {
                    $('html, body').animate({
                        scrollTop: clone_status_classes.offset().top - 70
                    }, 2000);
                });
            }
        });

        /* Колір статусу зберігається без решітки, тому інпуту віддаємо її окремо.
           Записуємо назад лише те, що вибрав користувач: у порожнього рядка
           значення має лишитись порожнім, а не стати чорним. */
        var colorField = function (input) {
            return $(input).closest('.okay_list_order_stg_sts_label').find('input.hidden');
        };

        $('input.fn_color').each(function () {
            var hex = colorField(this).val();
            if (/^[0-9a-f]{3}$/i.test(hex)) {
                hex = hex.replace(/^(.)(.)(.)$/, '$1$1$2$2$3$3');
            }
            if (/^[0-9a-f]{6}$/i.test(hex)) {
                this.value = '#' + hex;
            }
        });

        $(document).on('input', 'input.fn_color', function () {
            colorField(this).val(this.value.replace('#', ''));
            $(this).closest('[data-hint]').attr('data-hint', this.value);
        });

    });
</script>
{/literal}
