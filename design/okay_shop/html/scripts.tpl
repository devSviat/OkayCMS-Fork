<script>

    {foreach $smarty.session.dynamic_js.js_vars as $var=>$value}
        okay.{$var} = {$value|escape};
    {/foreach}

    okay.max_order_amount = {$settings->max_order_amount|escape};

    /*Скидання фільтра*/
    {if in_array($controller, ['ProductsController', 'BrandController', 'BrandsController', 'CategoryController'])}
        $(document).on('click', '.fn_filter_reset', function () {
            var date = new Date(0);
            document.cookie = "price_filter=; path=/; expires=" + date.toUTCString();
        });

        {if $settings->deferred_load_features}
            {if $settings->features_cache_ttl > 0}
                {literal}
                window.featuresCache = {
                    /**
                     * timeout for cache in millis
                     * @type {number}
                     */
                    timeout: {/literal}{($settings->features_cache_ttl*1000)|intval}{literal},
                    DBVersion: 4,

                    init: function () {
                        let openRequest = indexedDB.open("features_cache", this.DBVersion);

                        // створюємо сховище
                        openRequest.onupgradeneeded = function() {
                            let db = openRequest.result;
                            if (!db.objectStoreNames.contains('features_cache_store')) {
                                db.createObjectStore('features_cache_store', {keyPath: 'key'});
                            }
                        }
                        return openRequest;
                    },
                    remove: function (key) {

                        let openRequest = this.init();
                        openRequest.onsuccess = function() {
                            let db = openRequest.result;
                            let transaction = db.transaction("features_cache_store", "readwrite");
                            let cacheObject = transaction.objectStore("features_cache_store");
                            let request = cacheObject.delete(key);

                            request.onsuccess = function () {

                                if (request.result !== undefined) {
                                    console.log('Remove cache for key: ' + key);
                                    return true;
                                }
                            }
                        }
                    },
                    get: function (key) {

                        const timeout = this.timeout

                        return new Promise(function(resolve, reject) {
                            let openRequest = featuresCache.init();
                            openRequest.onsuccess = function() {
                                let db = openRequest.result;
                                let transaction = db.transaction("features_cache_store", "readonly");
                                // отримати сховище об'єктів для роботи з ним
                                let cacheObject = transaction.objectStore("features_cache_store");
                                let request = cacheObject.get(key);
                                request.onsuccess = function () {

                                    if (request.result !== undefined) {

                                        let currDate = new Date().getTime();
                                        if ((currDate - request.result.expires) > featuresCache.timeout) {
                                            featuresCache.remove(request.result.key);
                                            reject();
                                            return;
                                        }
                                        console.log('Getting in cache for key: ' + key + ' TTL:' + Math.ceil((timeout - (currDate - request.result.expires)) / 1000));
                                        resolve(request.result.data);
                                    } else {
                                        reject();
                                    }
                                }
                            }

                            openRequest.onerror = function(event) {
                                reject();
                            };

                        });
                    },
                    set: function (key, cachedData) {
                        let openRequest = this.init();
                        openRequest.onsuccess = function() {
                            let db = openRequest.result;
                            let transaction = db.transaction("features_cache_store", "readwrite");
                            // отримати сховище об'єктів для роботи з ним
                            let cacheObject = transaction.objectStore("features_cache_store");

                            let request = cacheObject.put({
                                key: key,
                                expires: new Date().getTime(),
                                data: cachedData
                            });

                            request.onsuccess = function() {
                                console.log("Setting in cache for key: ", key);
                            };

                        }
                    },
                    clearWrong: function () {
                        let currDate = new Date().getTime();
                        let openRequest = this.init();

                        openRequest.onsuccess = function() {
                            let db = openRequest.result;
                            let transaction = db.transaction("features_cache_store", "readonly");
                            let cacheObject = transaction.objectStore("features_cache_store");
                            let request = cacheObject.getAll();

                            request.onsuccess = function () {
                                if (request.result !== undefined) {
                                    if (request.result.length) {
                                        for (let i = 0; i < request.result.length; i++) {
                                            if ((currDate - request.result[i].expires) > featuresCache.timeout) {
                                                featuresCache.remove(request.result[i].key);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                };
                {/literal}

                $(function() {
                    console.log('Init script');
                    window.featuresCache.clearWrong();

                    if (window.featuresCache.timeout > 0) {
                        if (window.indexedDB) {
                            window.featuresCache.get('{$filterCacheKey|escape}').then(setFeaturesBlock).then(null, getAjaxFeatures);
                        } else {
                            console.warn('indexedDB not supported');
                            getAjaxFeatures();
                        }
                    }
                });
            {else}
                $(function() {
                    getAjaxFeatures();
                });
            {/if}

            function getAjaxFeatures() {
                $.ajax({
                    url: '{url_generator route=$ajax_filter_route url=$url filtersUrl=$filtersUrl keyword=$keyword absolute=true}',
                    dataType: 'json',
                    cache: true,
                    success: function (data) {
                        setFeaturesBlock(data);
                        {if $settings->features_cache_ttl > 0}
                            featuresCache.set('{$filterCacheKey|escape}', data);
                        {/if}
                    },
                });
            }

            function setFeaturesBlock(data) {
                $('.fn_features').html(data.features);
                $('.fn_selected_features').html(data.selected_features);
                price_slider_init();
                $(".lazy").each(function(){
                    let myLazyLoad = new LazyLoad({
                        elements_selector: ".lazy"
                    });
                });
            }
        {/if}
    {/if}

    /* Mobile menu */
    $(function(){
        var $main_nav = $('.fn_mobile_menu');
        var $toggle = $('.fn_menu_switch');
        var defaultData = {
            maxWidth: false,
            navClass: 'mobile_nav',
            customToggle: $toggle,
            levelTitles: true,
            insertClose: -1,
            labelBack: '{$lang->mobile_menu_prev|escape}',
            labelClose: '{$lang->mobile_menu_close|escape}',
            closeLevels: false
        };
        $main_nav.hcOffcanvasNav(defaultData);
    });

    /* Показати все у фільтрах за властивостями та у футері категорії */
    $( document ).on( 'click', '.fn_view_all', function(e) {
        $(this).closest('.fn_view_content').toggleClass('opened');
        $('.fn_view_all').not($(this)).html('{$lang->filter_view_show|escape}');
        $('.fn_view_all').not($(this)).closest('.fn_view_content').removeClass('opened');
        if ($(this).closest('.fn_view_content').hasClass('opened')) {
            $(this).html('{$lang->filter_view_hide|escape}');
        } else {
            $(this).html('{$lang->filter_view_show|escape}');
        }
        return false;
    });

    /* Предзаказ */
    okay.is_preorder = {$settings->is_preorder|escape};

    /* Помилка при надсиланні коментаря в пості */
    {if $controller == 'BlogController' && $error}
        /* Перехід за якорем до форми */
        $( window ).on( 'load', function() {
            location.href = location.href + '#fn_blog_comment';
            $( '#fn_blog_comment' ).trigger( 'submit' );
        } );
    {/if}

    {* Зворотний дзвінок, надсилання форми *}
    {if $call_sent}
        $( function() {
            $.fancybox.open( {
                src: '#fn_callback_sent',
                type : 'inline',
            } );
        } );
    {elseif $call_error}
        $(function() {
            $.fancybox.open({
                src: '#fn_callback',
                type : 'inline'
            });
        });
    {/if}

    {* Картка товару, помилка у формі *}
    {if $controller == 'ProductController' && $error}
        $( window ).on( 'load', function() {
            $( '.tabs__navigation a' ).removeClass( 'selected' );
            $( '.tab' ).hide();
            $( 'a[href="#comments"]' ).addClass( 'selected' );
             $( '#comments').show();
        } );
    {* Картка товару, надсилання коментаря *}
    {elseif $controller == 'ProductController'}
        $( window ).on( 'load', function() {
            if( location.hash.search('comment') !=-1 ) {
                $( '.tabs__navigation a' ).removeClass( 'selected' );
                $( '.tab' ).hide();
                $( 'a[href="#comments"]' ).addClass( 'selected' );
                 $( '#comments').show();
            }
        } );
    {/if}

    var form_enter_name = "{$lang->form_enter_name|escape}";
    var form_enter_phone = "{$lang->form_enter_phone|escape}: {$phone_example}";
    var form_error_captcha = "{$lang->form_error_captcha|escape}";
    var form_enter_email = "{$lang->form_enter_email|escape}";
    var form_enter_password = "{$lang->form_enter_password|escape}";
    var form_enter_message = "{$lang->form_enter_message|escape}";
    var form_enter_rating = "{$lang->form_enter_rating|escape}";

    if($(".fn_validate_product").length>0) {
        $(".fn_validate_product").validate({
            rules: {
                rating: "required",
                name: "required",
                text: "required",
                captcha_code: "required"
            },
            messages: {
                rating: form_enter_rating,
                name: form_enter_name,
                text: form_enter_message,
                captcha_code: form_error_captcha
            },
            /* Радіо-група малює пʼять міток; без цього помилка сідає біля
               першої зірки й розриває ряд. */
            errorPlacement: function (error, element) {
                if (element.attr("name") === "rating") {
                    error.appendTo(element.closest(".review_rating, .vs-form__row"));
                    return;
                }
                error.insertAfter(element);
            }
        });
    }
    if($(".fn_validate_callback").length>0) {
        $(".fn_validate_callback").validate({
            rules: {
                callback_name: "required",
                callback_phone: "required",
                captcha_code: "required"
            },
            messages: {
                callback_name: form_enter_name,
                callback_phone: form_enter_phone,
                captcha_code: form_error_captcha
            }

        });
    }
    if($(".fn_validate_subscribe").length>0) {
        $(".fn_validate_subscribe").validate({
            rules: {
                subscribe_email: "required",
            },
            messages: {
                subscribe_email: form_enter_email
            }
        });
    }
    if($(".fn_validate_subscribe_blog").length>0) {
        $(".fn_validate_subscribe_blog").validate({
            rules: {
                subscribe_email: "required",
            },
            messages: {
                subscribe_email: form_enter_email
            }
        });
    }
    if($(".fn_validate_post").length>0) {
        $(".fn_validate_post").validate({
            rules: {
                name: "required",
                text: "required",
                captcha_code: "required"
            },
            messages: {
                name: form_enter_name,
                text: form_enter_message,
                captcha_code: form_error_captcha
            }
        });
    }

    if($(".fn_validate_feedback").length>0) {
        $(".fn_validate_feedback").validate({
            rules: {
                name: "required",
                email: {
                    required: true,
                    email: true
                },
                message: "required",
                captcha_code: "required"
            },
            messages: {
                name: form_enter_name,
                email: form_enter_email,
                message: form_enter_message,
                captcha_code: form_error_captcha
            }
        });
    }

    if($(".fn_validate_cart").length>0) {
        $(".fn_validate_cart").validate({
            rules: {
                name: "required",
                email: {
                    required: true,
                    email: true
                },
                captcha_code: "required"
            },
            messages: {
                name: form_enter_name,
                email: form_enter_email,
                captcha_code: form_error_captcha
            }
        });

		var submitted_cart = false;
        $('.fn_validate_cart').on('submit', function () {
            if ($('.fn_validate_cart').valid() === true) {
                if (submitted_cart === true) {
                    return false;
                } else {
                    submitted_cart = true;
                }
            }
        });
    }

    if($(".fn_validate_login").length>0) {
        $(".fn_validate_login").validate({
            rules: {
                email: "required",
                password: "required",
            },
            messages: {
                email: form_enter_email,
                password: form_enter_password
            }
        });
    }

    if($(".fn_validate_register").length>0) {
        $(".fn_validate_register").validate({
            rules: {
                name: "required",
                email: {
                    required: true,
                    email: true
                },
                password: "required",
                captcha_code: "required"
            },
            messages: {
                name: form_enter_name,
                email: form_enter_email,
                captcha_code: form_error_captcha,
                password: form_enter_password
            }
        });
    }

    {get_design_block block="front_scripts_after_validate"}


</script>
