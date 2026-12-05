"use strict";

Number.prototype.formatMoney = function (c, d, t) {
    var n = this,
        c = isNaN((c = Math.abs(c))) ? 2 : c,
        d = d == undefined ? "." : d,
        t = t == undefined ? "," : t,
        s = n < 0 ? "-" : "",
        i = parseInt((n = Math.abs(+n || 0).toFixed(c))) + "",
        j = (j = i.length) > 3 ? j % 3 : 0;
    return (
        s +
        (j ? i.substr(0, j) + t : "") +
        i.substr(j).replace(/(\d{3})(?=\d)/g, "$1" + t) +
        (c
            ? d +
            Math.abs(n - i)
                .toFixed(c)
                .slice(2)
            : "")
    );
};

jQuery(function ($) {
    sln_init($);
    if (salon.has_stockholm_transition == "yes") {
        $("body").on(
            "click",
            'a[target!="_blank"]:not(.no_ajax):not(.no_link)',
            function () {
                setTimeout(function () {
                    sln_init(jQuery);
                }, 2000);
            }
        );
    }
});

function sln_init($) {
    // CRITICAL: Initialize client_id from all available storage mechanisms
    // Must be called on every page load and after AJAX updates
    sln_initializeClientState($);
    
    // Initialize debug panel if enabled
    sln_initDebugPanel($);
    
    if ($("#salon-step-services").length || $("#salon-step-secondary").length) {
        let request_args = window.location.search.split("&");
        if (
            !request_args.find(
                (val) =>
                    val.startsWith("submit_services") ||
                    val.startsWith("?submit_services")
            ) &&
            !request_args.find((val) => val.startsWith("save_selected")) &&
            $("#salon-step-services").length &&
            !$('#salon-step-services[data-sln-direct-nav]').length
        ) {
            $('#salon-step-services input[type="checkbox"]').removeAttr(
                "checked"
            );
            if (!$(".sln-checkbox.is-checked").length) {
                $("#sln-step-submit").parent().addClass("sln-btn--disabled");
            }
        }
        if (
            request_args.find((val) => val.startsWith("save_selected")) ||
            request_args.find(
                (val) =>
                    val.startsWith("submit_services") ||
                    val.startsWith("?submit_services")
            )
        ) {
            $(document).scrollTop($("#sln-salon").offset().top);
            if ($(
                '#salon-step-services input[type="checkbox"][checked="checked"]'
            ).length) {
                $("#salon-step-services .sln-box--fixed_height").scrollTop(
                    $(
                        '#salon-step-services input[type="checkbox"][checked="checked"]'
                    ).offset().top -
                    $('#salon-step-services input[type="checkbox"]')
                        .first()
                        .offset().top -
                    100
                );
            }
        }
        if ($("#salon-step-services").length) {
            $(".sln-service-variable-duration--counter--minus").addClass(
                "sln-service-variable-duration--counter--button--disabled"
            );
        }
        request_args = request_args.filter(
            (item) => !item.startsWith("save_selected")
        );
        window.history.replaceState(
            {},
            document.title,
            window.location.pathname + request_args.join("&")
        );
        sln_serviceTotal($);

        // Live service search filter
        if ($("#salon-step-services").length) {
            var $searchInput = $("#sln-service-search-input");
            if ($searchInput.length) {
                var $list = $("#salon-step-services .sln-service-list");
                var noResultsMsg = $("#salon-step-services .sln-service-search").data("no-results") || "";

                $searchInput.val("");

                $searchInput.on("input.slnSearch", function () {
                    var q = $(this).val().toLowerCase().trim();
                    var $items = $list.find(".sln-list__item.sln-service");
                    var $clearBtn = $("#sln-service-search-clear");

                    $clearBtn.toggleClass("sln-service-search__clear--visible", q.length > 0);
                    $list.find(".sln-service-search__noresults").remove();

                    if (!q) {
                        $items.removeClass("sln-service--hidden");
                        $list.find(".sln-panel").each(function () {
                            if (!$(this).hasClass("sln-panel--search-forced")) return;
                            $(this).removeClass("sln-panel--search-forced");
                        });
                        return;
                    }

                    var totalVisible = 0;
                    $items.each(function () {
                        var name = $(this).find(".sln-list__item__name").text().toLowerCase();
                        var isChecked = $(this).find('input[type="checkbox"]').prop("checked");
                        var matches = name.indexOf(q) !== -1 || isChecked;
                        $(this).toggleClass("sln-service--hidden", !matches);
                        if (matches) totalVisible++;
                    });

                    // Auto-expand panels with matches, collapse panels with no matches
                    $list.find(".sln-panel").each(function () {
                        var $panel = $(this);
                        var $content = $panel.find(".sln-panel-content");
                        var $heading = $panel.find(".sln-panel-heading");
                        var visibleInPanel = $panel.find(".sln-list__item.sln-service:not(.sln-service--hidden)").length;
                        $panel.addClass("sln-panel--search-forced");
                        if (visibleInPanel > 0) {
                            $content.addClass("in").css("height", "");
                            $heading.removeClass("collapsed");
                        } else {
                            $content.removeClass("in").css("height", "0px");
                            $heading.addClass("collapsed");
                        }
                    });

                    if (totalVisible === 0 && noResultsMsg) {
                        $list.append('<div class="sln-service-search__noresults">' + noResultsMsg + "</div>");
                    }
                });

                $("#sln-service-search-clear").on("click.slnSearch", function () {
                    $searchInput.val("").trigger("input.slnSearch").focus();
                });
            }
        }
    }
    let discount_request_arg = window.location.search
        .replace("?", "")
        .split("&")
        .find((val) => val.startsWith("discount_id"));
    if (discount_request_arg !== undefined) {
        jQuery.ajax({
            url: salon.ajax_url,
            data: {
                action: "salon_discount",
                method: "ApplyDiscountIdOnStart",
                discount_id: discount_request_arg.split("=")[1],
                security: salon.ajax_nonce,
            },
            method: "POST",
            dataType: "json",
            success: function (data) {
                console.log(data);
            },
        });
    }
    if (typeof sln_select !== undefined && typeof sln_select == "function") {
        sln_select($);
    }
    if ($("#salon-step-attendant").length) {
        sln_attendantTotal($);
        // sln_stepAttendant($);
    }

    function box_fixed_height() {
        if ($(".sln-box--fixed_height").length) {
            $(".sln-box--fixed_height").each(function () {
                var el = $(this);
                var iHeight = el.height();
                var iScrollHeight = el.prop("scrollHeight");
                var diff = iScrollHeight - iHeight;
                if (diff > 1) {
                    el.addClass("sln-box--scrollable");
                } else {
                    el.removeClass("sln-box--scrollable");
                }
            });
        }
        $(".sln-box--fixed_height--")
            .css("position", "absolute")
            .css("opacity", "0");
        function sln_timeScroll() {
            var dateTable = $(".datetimepicker-days"),
                timeTable = $(".sln-box--fixed_height--"),
                //originalHeight = timeTable.outerHeight(true),
                originalHeight = timeTable.prop("scrollHeight"),
                otherHeight = $(".datetimepicker-days").outerHeight(true),
                timeTableHeight =
                    otherHeight -
                    $("#sln_timepicker_viewdate").outerHeight(true) -
                    30;
            if (originalHeight > timeTableHeight) {
                timeTable
                    .css("max-height", timeTableHeight)
                    .addClass("is_scrollable")
                    .css("position", "relative")
                    .css("opacity", "1");
            } else {
                timeTable.css("position", "relative").css("opacity", "1");
            }
        }
        // Namespaced + .off() first: these are bound to persistent window/document targets
        // and sln_init() re-runs on every AJAX step swap. Without de-duping, each swap added
        // another ajaxComplete handler that fired sln_timeScroll() on every site-wide AJAX.
        $(window).off("load.slnTimeScroll").on("load.slnTimeScroll", function () {
            setTimeout(function () {
                sln_timeScroll();
            }, 200);
        });
        $(window).off("resize.slnTimeScroll").on("resize.slnTimeScroll", function () {
            setTimeout(function () {
                sln_timeScroll();
            }, 200);
        });
        $(document).off("ajaxComplete.slnTimeScroll").on("ajaxComplete.slnTimeScroll", function (event, request, settings) {
            setTimeout(function () {
                sln_timeScroll();
            }, 200);
        });
        setTimeout(function () {
            sln_timeScroll();
        }, 200);
    }
    box_fixed_height();
    // Namespaced + .off() first: sln_init() runs on every AJAX step swap; document is
    // persistent, so a plain delegated .on() would stack duplicate handlers.
    $(document).off("shown.bs.tab.slnBoxHeight").on("shown.bs.tab.slnBoxHeight", 'a[data-toggle="tab"]', function (e) {
        // e.target // newly activated tab
        // e.relatedTarget // previous active tab
        box_fixed_height();
    });

    function bottombar_sticky() {
        if ($("#sln-salon").length && screen.width < 600) {
            var box = $("#sln-salon");
            var box_width = box.outerWidth();
            var window_width = $(window).width();
            var offset_left = box.offset().left;
            var offset_right = window_width - box_width - offset_left;
            var margin_left = (offset_left + 0) * -1;
            var margin_right = (offset_right + 0) * -1;
            var box_nu_width = window_width + " !important";

            //console.log(box_width + ' - ' + window_width + ' - ' + offset_left);
            //box.css( "margin-right", margin_right ).css( "max-width", "unset" ).css( "width", box_nu_width );
            //box.attr("style", "margin-left:" + margin_left + "px !important");
            //if(box.css('margin-right') == "0px") {

            if (!box.attr("style")) {
                box.attr(
                    "style",
                    "width:" +
                    window_width +
                    "px; margin-right:" +
                    margin_right +
                    "px !important; margin-left:" +
                    margin_left +
                    "px !important;"
                );
            }
            var newStyle = box.attr("style");
            box.addClass("fadedIn");
            setTimeout(function () { }, 1000);
            if ($("#sln-box__bottombar").length) {
                var bar = $("#sln-box__bottombar");
                var bar_width = bar.width();
                var bar_offset_left = bar.offset().left;
                var bar_offset_right =
                    window_width - bar_width - bar_offset_left;
                var bar_margin_left = (bar_offset_left + 0) * -1;
                var bar_margin_right = (bar_offset_right + 0) * -1;
                //bar.css( "margin-left", bar_margin_left ).css( "margin-right", bar_margin_right ).css( "max-width", "unset" );
                //$("#sln-box__bottombar.col-xs-12").css( "width", window_width );
                const aboutUsObserver = new IntersectionObserver(
                    (entries, observer) => {
                        entries.forEach((entry) => {
                            if (entry.isIntersecting) {
                                $("#sln-box__bottombar").addClass(
                                    "sln-box__bottombar--notsticky"
                                );
                                //$("#sln-box__bottombar").toggleClass("underlined");
                            } else {
                                $("#sln-box__bottombar").removeClass(
                                    "sln-box__bottombar--notsticky"
                                );
                            }
                        });
                    },
                    {}
                );
                aboutUsObserver.observe($("#sln-salon__follower")[0]);
            }
        }
    }
    bottombar_sticky();
    var window_width = $(window).width();
    // Namespaced + .off() first: window is persistent and sln_init() re-runs on every step
    // swap, so a plain .resize() would stack duplicate handlers.
    $(window).off("resize.slnBottombar").on("resize.slnBottombar", (event) => {
        if ($(window).width() != window_width) {
            bottombar_sticky();
        }
    });
    function attendants_hor_scroll() {
        //const slider = document.querySelector('.sln-list__horscroller__in');
        const sliders = document.querySelectorAll(".sln-list__horscroller__in");
        let isDown = false;
        let startX;
        let scrollLeft;
        for (const slider of sliders) {
            slider.addEventListener("mousedown", (e) => {
                isDown = true;
                slider.classList.add("active");
                startX = e.pageX - slider.offsetLeft;
                scrollLeft = slider.scrollLeft;
            });
            slider.addEventListener("mouseleave", () => {
                isDown = false;
                slider.classList.remove("active");
            });
            slider.addEventListener("mouseup", () => {
                isDown = false;
                slider.classList.remove("active");
            });
            slider.addEventListener("mousemove", (e) => {
                if (!isDown) return;
                e.preventDefault();
                const x = e.pageX - slider.offsetLeft;
                const walk = (x - startX) * 3; //scroll-fast
                slider.scrollLeft = scrollLeft - walk;
                //console.log(walk);
            });
        }
    }
    attendants_hor_scroll();
    function step_description() {
        $(
            "#sln-salon .sln-list__item .sln-list__item__description.sln-list__item__description__toggle"
        ).each(function () {
            $(this).on("click", function (e) {
                $(this)
                    .closest(".sln-list__item")
                    .toggleClass("sln-list__item--moredesc");
                $(this)
                    .closest(".sln-list__item")
                    .find(".sln-list__item__errors")
                    .toggleClass("sln-list__item__errors--pushed");
                e.preventDefault();
                e.stopPropagation();
            });
        });
    }
    step_description();

    if ($("#salon-step-forecast").length) {
        sln_stepForecast($);
    }

    if ($("#salon-step-date").length) {
        sln_stepDate($);
    }

    if ($("#salon-step-summary").length) {
        sln_stepSummary($);
    }

    if (!$("#salon-step-date").length) {
        if ($("#salon-step-summary").length && $('#start-over').length) {
            $('.sln-btn--prevstep a').removeAttr("data-salon-data");
            $('.sln-btn--prevstep a').removeAttr("href");
            $('#sln-step-submit').text($('#sln-step-submit-complete').text());
            $('.sln-btn--prevstep a').text($('#start-over').text());
            $('.sln-btn--prevstep a').click(function (e) {
                location.href = location.origin + location.pathname;
            });
        }
        if ($("#salon-step-details").length) {
            $("a.tec-link").on("click", function (e) {
                e.preventDefault();
                var href = $(this).attr("href");
                var locHref = window.location.href;
                var hrefGlue = href.indexOf("?") == -1 ? "?" : "&";
                var locHrefGlue = locHref.indexOf("?") == -1 ? "?" : "&";
                window.location.href =
                    href +
                    hrefGlue +
                    "redirect_to=" +
                    encodeURI(locHref + locHrefGlue + "sln_step_page=details");
            });
        }
        if ($('[data-salon-click="fb_login"]').length) {
            if (window.fbAsyncInit === undefined) {
                if (salon.fb_app_id !== undefined) {
                    sln_facebookInit();
                } else {
                    jQuery("[data-salon-click=fb_login]").remove();
                }
            } else {
                jQuery("[data-salon-click=fb_login]")
                    .off("click")
                    .on("click", function () {
                        FB.login(
                            function () {
                                sln_facebookLogin();
                            },
                            { scope: "email" }
                        );

                        return false;
                    });
            }
        }
        $('#sln-salon-booking [data-salon-toggle="next"]').on(
            "click",
            function (e) {
                var form = $(this).closest("form");
                $(
                    "#sln-salon input.sln-invalid,#sln-salon textarea.sln-invalid,#sln-salon select.sln-invalid"
                ).removeClass("sln-invalid");

                if ($(form).has(".sln-file").length > 0) {
                    if ($('.sln-file input[type="file"]').data("required")) {
                        let filesAmount = $(form).find(
                            ".sln-file .sln-file__list li input"
                        ).length;

                        if (filesAmount > 0) {
                            $('.sln-file input[type="file"]').removeAttr(
                                "required"
                            );
                        } else {
                            $('.sln-file input[type="file"]').attr("required");
                        }
                    }
                }
                if (form[0].checkValidity()) {
                    let form_data = null;
                    if (form.attr("enctype") == "multipart/form-data") {
                        form_data = new FormData(form[0]);
                        let sln_data = $(this).data("salon-data").split("&");
                        for (let i = 0; i < sln_data.length; i++) {
                            form_data.append(
                                sln_data[i].split("=")[0],
                                sln_data[i].split("=")[1]
                            );
                        }
                    } else {
                        form_data =
                            form.serialize() + "&" + $(this).data("salon-data");
                    }

                    // Lock the submit button immediately so a rapid second click cannot
                    // queue a duplicate submission (works together with the in-flight guard
                    // inside sln_loadStep). Cleared in sln_loadStep's AJAX "complete".
                    $(this)
                        .attr("disabled", true)
                        .parent()
                        .addClass("sln-btn--disabled");
                    sln_loadStep($, form_data);
                } else {
                    $(
                        "#sln-salon input:invalid,#sln-salon textarea:invalid,#sln-salon select:invalid"
                    )
                        .addClass("sln-invalid")
                        .attr("placeholder", salon.checkout_field_placeholder);

                    $(
                        "#sln-salon input:invalid,#sln-salon textarea:invalid,#sln-salon select:invalid"
                    )
                        .parent()
                        .addClass("sln-invalid-p")
                        .attr("data-invtext", salon.checkout_field_placeholder);
                }
                chooseAsistentForMe = undefined;
                return false;
            }
        );

        if ($(".sln-file__content").length) {
            const dropInputParents =
                document.querySelectorAll(".sln-file__content");
            dropInputParents.forEach((dropInputParent) => {
                window.addEventListener(
                    "dragenter",
                    function (e) {
                        //if (e.target.id != dropzoneId) {
                        if (
                            !e.target.classList.contains("sln-input--file__act")
                        ) {
                            e.preventDefault();
                            e.dataTransfer.effectAllowed = "none";
                            e.dataTransfer.dropEffect = "none";
                        }
                        dropInputParent.classList.add(
                            "sln-file__content--draghover"
                        );
                        //console.log('dragenter');
                    },
                    false
                );

                window.addEventListener("dragover", function (e) {
                    if (!e.target.classList.contains("sln-file__act")) {
                        e.preventDefault();
                        e.dataTransfer.effectAllowed = "none";
                        e.dataTransfer.dropEffect = "none";
                    }
                    dropInputParent.classList.add(
                        "sln-file__content--draghover"
                    );
                    //console.log('dragover');
                });

                window.addEventListener("dragleave", function (e) {
                    if (!e.target.classList.contains("sln-file__act")) {
                        e.preventDefault();
                        e.dataTransfer.effectAllowed = "none";
                        e.dataTransfer.dropEffect = "none";
                    }
                    dropInputParent.classList.remove(
                        "sln-file__content--draghover"
                    );
                    //console.log('drop');
                });

                window.addEventListener("drop", function (e) {
                    if (!e.target.classList.contains("sln-file__act")) {
                        e.preventDefault();
                        e.dataTransfer.effectAllowed = "none";
                        e.dataTransfer.dropEffect = "none";
                    }
                    dropInputParent.classList.remove(
                        "sln-file__content--draghover"
                    );
                    //console.log('drop');
                });

                dropInputParent.addEventListener("dragenter", function (e) {
                    this.classList.add("sln-file__content--draghover--fine");
                    //console.log('dragover');
                });
                dropInputParent.addEventListener("dragover", function (e) {
                    this.classList.add("sln-file__content--draghover--fine");
                    //console.log('dragover');
                });
                dropInputParent.addEventListener("dragleave", function (e) {
                    this.classList.remove("sln-file__content--draghover--fine");
                    //console.log('dragover');
                });
                dropInputParent.addEventListener("drop", function (e) {
                    this.classList.remove("sln-file__content--draghover--fine");
                    //console.log('dragover');
                });
                // dropInputParents.forEach END
            });
        }
    }
    if ($("#sln-go-to-thankyou").length) {
        let countdown = 15;
        $(".sln-go-to-thankyou-number").text(countdown);
        setInterval(function () {
            $(".sln-go-to-thankyou-number").text(--countdown);
        }, 1000);
        setTimeout(function () {
            window.location.replace($("#sln-go-to-thankyou").attr("href"));
        }, countdown * 1000);
    }

    $('#sln-salon-booking [data-salon-toggle="direct"]').on("click", async function (e) {
        e.preventDefault();
        const button = $(this);
        const form = button.closest("form");

        // Lock the button immediately so the user cannot trigger a second payment
        // request while the overbooking check or sln_loadStep AJAX is in-flight.
        button.addClass('sln-pay-btn--loading');

        // Validate overbooking on "Pay later" (or similar) button click
        if (button.attr('href').includes('submit_summary=next')) {
            const isBookingValid = await sln_checkOverbooking(this);

            if (!isBookingValid) {
                // Remaining-balance Stripe checkout already holds the slot. A failed
                // overbooking check must not block Pay Now on that page.
                const salonData = String(button.attr('data-salon-data') || '');
                const payingRemaining = new URLSearchParams(window.location.search).has('pay_remaining_amount')
                    && salonData.indexOf('op=create') !== -1;
                if (!payingRemaining) {
                    button.removeClass('sln-pay-btn--loading');
                    alert(salon.txt_overbooking);
                    location.reload();
                    return false;
                }
            }
        }

        let formData = form.serialize();
        
        // CRITICAL FIX: Extract critical fields that may be disabled during validation
        // serialize() excludes disabled fields, causing data loss on Safari and mobile browsers
        // This explicitly extracts date/time/service/attendant regardless of disabled state
        let criticalData = sln_extractCriticalBookingFields(form);
        if (criticalData) {
            formData += '&' + criticalData;
        }
        
        const selectedAttendant = $('input[name="sln[attendant]"]:checked').val();

        if (selectedAttendant && !formData.includes('sln[attendant]')) {
            formData += '&sln[attendant]=' + selectedAttendant;
        }

        sln_loadStep($, formData + "&" + $(this).data("salon-data"));
        chooseAsistentForMe = "0";
        return false;
    });

    // Validate overbooking on "Pay Now" (or similar) button click
    $('a[href*="submit_summary=next"]:not([data-salon-toggle])').off('click').on('click', async function (e) {
        e.preventDefault();

        const button = $(this);

        // Lock the button immediately so the user cannot click it again while the
        // overbooking check is in-flight and while the browser navigates to the
        // payment gateway. The spinner is added via the CSS ::after pseudo-element.
        button.addClass('sln-pay-btn--loading');

        // build data for check, including assistant
        const form = button.closest('form');
        let checkData = {};

        // collect data from form
        const formArray = form.serializeArray();
        formArray.forEach(item => {
            checkData[item.name] = item.value;
        });

        // add selected assistant if not present
        if (!checkData['sln[attendant]'] && !checkData['sln[attendants]']) {
            const selectedAttendant = $('input[name="sln[attendant]"]:checked').val();
            if (selectedAttendant) {
                checkData['sln[attendant]'] = selectedAttendant;
            }
        }

        // build data string for AJAX
        let dataString = $.param(checkData) + "&action=salon&method=checkOverbooking&security=" + salon.ajax_nonce;

        try {
            const response = await $.ajax({
                url: salon.ajax_url,
                data: dataString,
                method: "POST",
                dataType: "json",
            });
            const urlParams = new URLSearchParams(window.location.search);

            if (response.success) {
                // add assistant to URL if needed
                let href = button.attr('href');
                if (checkData['sln[attendant]'] && !href.includes('sln[attendant]')) {
                    href += '&sln[attendant]=' + checkData['sln[attendant]'];
                }
                // Button stays locked — page is navigating to the payment gateway.
                window.location = href;
            } else {
                if (urlParams.has('pay_remaining_amount')) {
                    let href = button.attr('href');
                    if (checkData['sln[attendant]'] && !href.includes('sln[attendant]')) {
                        href += '&sln[attendant]=' + checkData['sln[attendant]'];
                    }
                    window.location = href;
                } else {
                    // Overbooking: restore the button so the user can act on the alert.
                    button.removeClass('sln-pay-btn--loading');
                    alert(salon.txt_overbooking);
                    location.reload();
                }

            }
        } catch (error) {
            // Network/server error: restore the button so the user can retry.
            button.removeClass('sln-pay-btn--loading');
            console.error('Overbooking check error:', error);
            alert('Error checking availability');
        }
    });

    async function sln_checkOverbooking(button) {
        const form = $(button).closest('form');
        let data = form.serialize();
        
        // CRITICAL FIX: Extract critical fields that may be disabled during validation
        // serialize() excludes disabled fields, causing data loss on Safari and mobile browsers
        let criticalData = sln_extractCriticalBookingFields(form);
        if (criticalData) {
            data += '&' + criticalData;
        }

        if (!data.includes('sln[attendant]') && !data.includes('sln[attendants]')) {
            const selectedAttendant = $('input[name="sln[attendant]"]:checked').val();
            if (selectedAttendant) {
                data += '&sln[attendant]=' + selectedAttendant;
            }
        }

        data += "&action=salon&method=checkOverbooking&security=" + salon.ajax_nonce;

        try {
            const response = await $.ajax({
                url: salon.ajax_url,
                data: data,
                method: "POST",
                dataType: "json",
            });

            return Boolean(response.success);
        } catch (error) {
            console.error('sln_checkOverbooking AJAX error:', error);
            return false;
        }
    }

    $('#sln-salon-booking #sln_note').on('change',
        function (e) {
            let data = $(this).closest("form").serialize();
            data += "&action=salon&method=SaveNote&security=" + salon.ajax_nonce;
            let request_arr = {
                url: salon.ajax_url,
                method: "POST",
                dataType: "json",
                data: data,
            };
            $.ajax(request_arr);
        }
    );

    $(".sln-file input[type=file]").on("change", function (e) {
        let file_list = $(this).parent().find(".sln-file__list");
        //if(!file_list.children().length){
        //    $(this).parent().find('label:last-child').text(' ').addClass('sln-input-file--select')
        //}
        $(".sln-file__errors").remove();
        $(".sln-file__progressbar__wrapper").remove();

        var formData = new FormData();
        formData.append("action", "salon");
        formData.append("method", "UploadFile");
        formData.append("security", salon.ajax_nonce);
        formData.append("file", this.files[0]);

        let file_name = this.files[0].name;
        this.files = undefined;
        this.value = "";

        var self = this;
        file_list.append(
            $(
                '<li class="sln-file__progressbar__wrapper"><div class="sln-file__progressbar"><div class="sln-file__progressbar__value"></div></div><div class="sln-file__progressbar__percentage"></div></li>'
            )
        );

        $.ajax({
            xhr: function () {
                var xhr = new window.XMLHttpRequest();

                xhr.upload.addEventListener(
                    "progress",
                    function (evt) {
                        if (evt.lengthComputable) {
                            var percentComplete = evt.loaded / evt.total;
                            percentComplete = parseInt(percentComplete * 100);
                            //console.log(percentComplete);

                            $(".sln-file__progressbar__value").css(
                                "width",
                                percentComplete + "%"
                            );
                            $(".sln-file__progressbar__percentage").text(
                                percentComplete + "%"
                            );

                            if (percentComplete === 100) {
                            }
                        }
                    },
                    false
                );

                return xhr;
            },
            url: salon.ajax_url,
            type: "POST",
            data: formData,
            contentType: false,
            processData: false,
            dataType: "json",
            success: function (result) {
                $(".sln-file__progressbar__wrapper").remove();
                if (result.success) {
                    let input_file =
                        '<input type="hidden" name="' +
                        $(self).attr("name") +
                        '" value="' +
                        result.file +
                        '">';
                    file_list.append(
                        $(
                            '<li><i class="sr-only">delete</i><span class="sln-file__name">' +
                            file_name +
                            '</span><span class="sln-file__remove"></span></li>'
                        ).append(input_file)
                    );
                    file_list
                        .children()
                        .last()
                        .find(".sln-file__remove")
                        .on("click", function (e) {
                            e.stopPropagation();
                            var self = this;
                            $.post(
                                salon.ajax_url,
                                {
                                    action: "salon",
                                    method: "RemoveUploadedFile",
                                    security: salon.ajax_nonce,
                                    file: result.file,
                                },
                                function () {
                                    $(self).closest("li").remove();
                                }
                            );
                        });
                } else {
                    file_list.append(
                        $(
                            '<li class="sln-file__errors">' +
                            result.errors.join(",") +
                            "</li>"
                        )
                    );
                }
            },
        });
    });

    // CHECKBOXES
    $("#sln-salon input:checkbox").each(function () {
        $(this).on("change", function () {
            if ($(this).is(":checked")) {
                $(this).parent().addClass("is-checked");
            } else {
                $(this).parent().removeClass("is-checked");
            }
            if (
                !$(".sln-checkbox.is-checked").length &&
                $("#salon-step-services").length
            ) {
                $("#sln-step-submit").parent().addClass("sln-btn--disabled");
            } else {
                $("#sln-step-submit").parent().removeClass("sln-btn--disabled");
            }
        });
    });
    // RADIOBOXES
    $("#sln-salon input:radio").each(function () {
        $(this).on("click", function () {
            var name = jQuery(this).attr("name");
            jQuery(".is-checked").each(function () {
                if (jQuery(this).find("input").attr("name") == name) {
                    $(this).removeClass("is-checked");
                }
            });
            $(this).parent().toggleClass("is-checked");
        });
    });

    $(".sln-icon-sort").on("click", function () {
        let sorted_attendants = [];
        let $this = $(this);
        $this.addClass("active");
        if ($this.hasClass("sln-icon-sort--down")) {
            $this
                .closest(".row")
                .find(".sln-icon-sort--up")
                .removeClass("active");
            $this
                .closest(".sln-attendant-list")
                .find("label")
                .each(function (ind, attendant) {
                    if (
                        $(attendant).find("input").val() == 0 ||
                        $(attendant).find("input").val() == undefined
                    ) {
                        return true;
                    }
                    if (
                        $(attendant).hasClass("DEC") ||
                        !$(attendant).hasClass("INC")
                    ) {
                        return false;
                    }
                    $(attendant).addClass("DEC").removeClass("INC");
                    sorted_attendants.push($(attendant).clone());
                    $(attendant).remove();
                });
        }
        if ($this.hasClass("sln-icon-sort--up")) {
            $this
                .closest(".row")
                .find(".sln-icon-sort--down")
                .removeClass("active");
            $this
                .closest(".sln-attendant-list")
                .find("label")
                .each(function (ind, attendant) {
                    if (
                        $(attendant).find("input").val() == 0 ||
                        $(attendant).find("input").val() == undefined
                    ) {
                        return true;
                    }
                    if ($(attendant).hasClass("INC")) {
                        return false;
                    }
                    $(attendant).addClass("INC").removeClass("DEC");
                    sorted_attendants.push($(attendant).clone());
                    $(attendant).remove();
                });
        }
        if (sorted_attendants.length) {
            sorted_attendants = sorted_attendants.reverse();
            sorted_attendants.forEach(function (el) {
                $this.closest(".sln-attendant-list").append(el);
                $(el)
                    .on("change", function () {
                        evalTot();
                    })
                    .on("click", function () {
                        var name = jQuery(this).attr("name");
                        jQuery(".is-checked").each(function () {
                            if (
                                jQuery(this).find("input").attr("name") == name
                            ) {
                                $(this).removeClass("is-checked");
                            }
                        });
                        $(this).parent().toggleClass("is-checked");
                    });
            });
        }
    });

    $(".sln-edit-text").on("change", function () {
        var data =
            "key=" +
            $(this).attr("id") +
            "&value=" +
            $(this).val() +
            "&action=salon&method=SetCustomText&security=" +
            salon.ajax_nonce;
        $.ajax({
            url: salon.ajax_url,
            data: data,
            method: "POST",
            dataType: "json",
            success: function (data) { },
            error: function (data) {
                alert("error");
                //console.log(data);
            },
        });
        return false;
    });

    $("div.editable").on("click", function () {
        var self = $(this);
        self.addClass("focus");
        var text = self.find(".text");
        var input = self.find("input");
        input.val(text.text().trim()).trigger("focus");
    });

    $("div.editable .input input").on("blur", function () {
        var self = $(this);
        var div = self.closest(".editable");
        div.removeClass("focus");
        var text = div.find(".text");
        text.html(self.val());
    });

    $("#sln_no_user_account")
        .on("change", function () {
            if ($(this).is(":checked")) {
                $("#sln_password")
                    .attr("disabled", "disabled")
                    .parent()
                    .css("display", "none");
                $("#sln_password_confirm")
                    .attr("disabled", "disabled")
                    .parent()
                    .css("display", "none");
                $(".sln-customer-fields").hide();
                $(this).closest("form").addClass("sln-guest-checkout-form");
            } else {
                $("#sln_password")
                    .attr("disabled", false)
                    .parent()
                    .css("display", "block");
                $("#sln_password_confirm")
                    .attr("disabled", false)
                    .parent()
                    .css("display", "block");
                $(".sln-customer-fields").show();
                $(this).closest("form").removeClass("sln-guest-checkout-form");
            }
        })
        .trigger("change");

    sln_createRatings(true, "star");

    if (typeof sln_createSelect2Full !== "undefined") {
        sln_createSelect2Full($);
    }
    sln_salonBookingCalendarInit();

    $(".sln-help-button").on("click", function () {
        window.Beacon("toggle");
        return false;
    });

    setTimeout(function () {
        $(".sln-service-list .sln-panel-heading").each(function () {
            $(this).replaceWith($(this).clone());
        });
    }, 0);

    var input = document.querySelector("#sln_phone");

    if (input && $("#sln_sms_prefix").length) {
        function getCountryCodeByDialCode(dialCode) {
            var countryData = window.intlTelInputGlobals.getCountryData();
            var countryCode = "";
            countryData.forEach(function (data) {
                if (data.dialCode == dialCode) {
                    countryCode = data.iso2;
                }
            });
            return countryCode;
        }

        var iti = window.intlTelInput(input, {
            initialCountry: getCountryCodeByDialCode(
                ($("#sln_sms_prefix").val() || "").replace("+", "")
            ),
            separateDialCode: true,
            autoHideDialCode: true,
            nationalMode: false,
        });

        // The library measures the flag button width synchronously at init time to
        // set padding-left.  When intlTelInput is initialised right after an AJAX
        // replaceWith() call the dial-code text (+44 etc.) may not yet have a
        // rendered width, so the library ends up with ~52 px — too narrow — and the
        // typed number visually overlaps the dial-code section.  Waiting one frame
        // guarantees that the browser has performed a full layout pass and that
        // selectedFlag.offsetWidth includes the dial-code text width.
        requestAnimationFrame(function () {
            var selectedFlag = input.parentNode &&
                input.parentNode.querySelector(".iti__selected-flag");
            if (selectedFlag && selectedFlag.offsetWidth > 0) {
                input.style.paddingLeft = (selectedFlag.offsetWidth + 6) + "px";
            }
        });

        // If the stored phone number is in E.164 format (e.g. +447478730730),
        // detect the dial code, update the flag, and strip the prefix from the
        // input so only the local number is shown. We do this manually instead
        // of relying on iti.setNumber() because setNumber() requires utilsScript
        // to be loaded in order to correctly parse and reformat the number.
        var currentVal = $(input).val();
        if (currentVal && currentVal.charAt(0) === "+") {
            iti.setNumber(currentVal);
            var dialCode = iti.getSelectedCountryData().dialCode;
            if (dialCode) {
                var prefix = "+" + dialCode;
                var inputVal = $(input).val();
                if (inputVal.indexOf(prefix) === 0) {
                    $(input).val(inputVal.slice(prefix.length).trim());
                }
            }
        }

        input.addEventListener("keydown", function (event) {
            if (
                /[^0-9]/.test(event.key) &&
                !/(Backspace)|(Enter)|(Tab)|(ArrowLeft)|(ArrowRight)|(Delete)/.test(
                    event.key
                )
            ) {
                event.preventDefault();
            }
        });

        input.addEventListener("countrychange", function () {
            if (iti.getSelectedCountryData().dialCode) {
                $("#sln_sms_prefix").val(
                    "+" + iti.getSelectedCountryData().dialCode
                );
            }
        });
        input.addEventListener("blur", function () {
            if (iti.getSelectedCountryData().dialCode) {
                $(input).val(
                    $(input)
                        .val()
                        .replace(
                            "+" + iti.getSelectedCountryData().dialCode,
                            ""
                        )
                );
            }
        });
    }

    sln_google_maps_places_api_callback();

    $('input[name="sln[customer_timezone]"]').val(
        new window.Intl.DateTimeFormat().resolvedOptions().timeZone
    );

    $(".sln-service-variable-duration--counter--plus").on("click", function () {
        var checkbox = $(this)
            .closest(".sln-service")
            .find('input[type="checkbox"][name*="sln[services]"]');

        if (
            $(this).hasClass(
                "sln-service-variable-duration--counter--button--disabled"
            ) ||
            checkbox.prop("disabled")
        ) {
            return false;
        }

        var counter = $(this)
            .closest(".sln-service-variable-duration--counter")
            .find(".sln-service-variable-duration--counter--value");

        counter.html(+counter.text().trim() + 1);

        if (+counter.text().trim() > 0) {
            $(this)
                .closest(".sln-service-variable-duration--counter")
                .find(".sln-service-variable-duration--counter--minus")
                .removeClass(
                    "sln-service-variable-duration--counter--button--disabled"
                );
            $(this)
                .closest(".sln-steps-info.sln-service-info")
                .find(".sln-steps-check .sln-checkbox input")
                .trigger("change");
        }

        if (!checkbox.prop("checked")) {
            checkbox.prop("checked", true);
            checkServices();
        }

        $(this)
            .closest(".sln-service-variable-duration--counter")
            .find(".sln-service-count-input")
            .val(+counter.text().trim());

        evalTot();

        if (
            +counter.text().trim() >=
            +$(this)
                .closest(".sln-service-variable-duration")
                .data("unitsPerSession")
        ) {
            $(this)
                .closest(".sln-service-variable-duration--counter")
                .find(".sln-service-variable-duration--counter--plus")
                .addClass(
                    "sln-service-variable-duration--counter--button--disabled"
                );
        }

        return false;
    });

    $(".sln-service-variable-duration--counter--minus").on(
        "click",
        function () {
            var checkbox = $(this)
                .closest(".sln-service")
                .find('input[type="checkbox"][name*="sln[services]"]');

            if (
                $(this).hasClass(
                    "sln-service-variable-duration--counter--button--disabled"
                ) ||
                checkbox.prop("disabled")
            ) {
                return false;
            }

            var counter = $(this)
                .closest(".sln-service-variable-duration--counter")
                .find(".sln-service-variable-duration--counter--value");

            counter.html(+counter.text().trim() - 1);

            if (+counter.text().trim() < 1) {
                $(this).addClass(
                    "sln-service-variable-duration--counter--button--disabled"
                );
                let input = $(this)
                    .closest(".sln-steps-info.sln-service-info")
                    .find(".sln-steps-check .sln-checkbox input");
                input.parent().removeClass("is-checked");
                input.removeAttr("checked").trigger("change");
            }

            checkServices();

            $(this)
                .closest(".sln-service-variable-duration--counter")
                .find(".sln-service-count-input")
                .val(+counter.text().trim());

            if (
                +counter.text().trim() <
                +$(this)
                    .closest(".sln-service-variable-duration")
                    .data("unitsPerSession")
            ) {
                $(this)
                    .closest(".sln-service-variable-duration--counter")
                    .find(".sln-service-variable-duration--counter--plus")
                    .removeClass(
                        "sln-service-variable-duration--counter--button--disabled"
                    );
            }

            evalTot();

            return false;
        }
    );

    $(".sln-service-variable-duration--counter--value").each(function () {
        $(this).html(
            $(this)
                .closest(".sln-service-variable-duration--counter")
                .find(".sln-service-count-input")
                .val()
        );
        $(this)
            .closest(".sln-service-variable-duration--counter")
            .find(".sln-service-variable-duration--counter--minus")
            .toggleClass(
                "sln-service-variable-duration--counter--button--disabled",
                +$(this).text().trim() < 1
            );
    });

    var $checkboxes = $('.sln-service-list input[type="checkbox"]');
    var $totalbox = $("#services-total");
    evalTot();
    function evalTot() {
        var tot = 0;
        $checkboxes.each(function () {
            var count =
                $(this)
                    .closest(".sln-service")
                    .find(".sln-service-count-input")
                    .val() || 1;
            if ($(this).is(":checked")) {
                tot += $(this).data("price") * count;
            }
        });
        var decimals = parseFloat(tot) === parseFloat(parseInt(tot)) ? 0 : 2;
        $totalbox.text(
            $totalbox.data("symbol-left") +
            ($totalbox.data("symbol-left") !== "" ? " " : "") +
            tot.formatMoney(
                decimals,
                $totalbox.data("symbol-decimal"),
                $totalbox.data("symbol-thousand")
            ) +
            ($totalbox.data("symbol-right") !== "" ? " " : "") +
            $totalbox.data("symbol-right")
        );
        $checkboxes.each(function () {
            var count =
                $(this)
                    .closest(".sln-service")
                    .find(".sln-service-count-input")
                    .val() || 1;
            var tot = $(this).data("price") * count;
            var decimals =
                parseFloat(tot) === parseFloat(parseInt(tot)) ? 0 : 2;
            $(this)
                .closest(".sln-service")
                .find(".sln-service-price-value")
                .text(
                    $totalbox.data("symbol-left") +
                    ($totalbox.data("symbol-left") !== "" ? " " : "") +
                    tot.formatMoney(
                        decimals,
                        $totalbox.data("symbol-decimal"),
                        $totalbox.data("symbol-thousand")
                    ) +
                    ($totalbox.data("symbol-right") !== "" ? " " : "") +
                    $totalbox.data("symbol-right")
                );
        });
        $checkboxes.each(function () {
            var count =
                $(this)
                    .closest(".sln-service")
                    .find(".sln-service-count-input")
                    .val() || 1;
            var tot = $(this).data("duration") * count;
            var hours = parseInt(tot / 60);
            var minutes = tot % 60;
            $(this)
                .closest(".sln-service")
                .find(".sln-service-duration")
                .text(
                    (hours < 10 ? "0" + hours : hours) +
                    ":" +
                    (minutes < 10 ? "0" + minutes : minutes)
                );
        });
    }

    function checkServices() {
        var form, data;
        if ($("#salon-step-services").length) {
            form = $("#salon-step-services");
            data =
                form.serialize() +
                "&action=salon&method=CheckServices&part=primaryServices&security=" +
                salon.ajax_nonce;
        } else if ($("#salon-step-secondary").length) {
            form = $("#salon-step-secondary");
            data =
                form.serialize() +
                "&action=salon&method=CheckServices&part=secondaryServices&security=" +
                salon.ajax_nonce;
        } else {
            return;
        }

        $.ajax({
            url: salon.ajax_url,
            data: data,
            method: "POST",
            dataType: "json",
            success: function (data) {
                if (!data.success) {
                    var alertBox = $(
                        '<div class="sln-alert sln-alert--problem sln-service-error"></div>'
                    );
                    $.each(data.errors, function () {
                        alertBox.append("<p>").html(this);
                    });
                } else {
                    $(".sln-alert.sln-service-error").remove();
                    if (data.services)
                        $.each(data.services, function (index, value) {
                            var checkbox = $("#sln_services_" + index);
                            var errorsArea = $("#sln_services_" + index)
                                .closest(".sln-service")
                                .find(".errors-area");
                            if (value.status == -1) {
                                var alertBox = $(
                                    '<div class="sln-alert sln-alert-medium sln-alert--problem sln-service-error visible"><p>' +
                                    value.error +
                                    "</p></div>"
                                );
                                checkbox
                                    .attr("checked", false)
                                    .attr("disabled", "disabled")
                                    .trigger("change");
                                errorsArea.html(alertBox);
                            } else if (value.status == 0) {
                                checkbox
                                    .attr("checked", false)
                                    .attr("disabled", false)
                                    .trigger("change");
                            } else if (value.status == 1) {
                                checkbox
                                    .attr("checked", true)
                                    .trigger("change");
                            }
                        });
                    evalTot();
                }
            },
        });
    }

    // Whole-row service toggle: outer wrapper is a div (nested labels broke mobile Safari).
    // Clicks inside .sln-checkbox use the real input/label only; synthetic checkbox.click()
    // bubbles with target=input and is ignored here to avoid double-toggle.
    var slnServiceRowClickSel =
        "#salon-step-services .sln-service-list .sln-list__item.sln-service, #salon-step-secondary .sln-service-list .sln-list__item.sln-service";
    $("#sln-salon")
        .off("click.slnServiceRow", slnServiceRowClickSel)
        .on("click.slnServiceRow", slnServiceRowClickSel, function (e) {
            var $target = $(e.target);
            if (
                $target.closest(
                    ".sln-checkbox, .sln-service-variable-duration, a, button, select, textarea, .errors-area, [data-sln-no-row-toggle]"
                ).length
            ) {
                return;
            }
            var cb = $(this).find(
                'input[type="checkbox"][name*="sln[services]"]'
            )[0];
            if (!cb || cb.disabled) {
                return;
            }
            cb.click();
        });

    // Reveal the form once all synchronous JS initialization is complete.
    // This removes the init loader overlay added by PHP to prevent FOUC.
    $("#sln-salon-booking").removeClass("sln-is-initializing");
}
/**
 * Get reCAPTCHA token for bot protection
 * @param {string} action - The action name for this request
 * @returns {Promise<string>} - Promise that resolves with the token
 */
function sln_getRecaptchaToken(action) {
    return new Promise(function(resolve, reject) {
        // Check if reCAPTCHA is enabled
        if (!salon.recaptcha_site_key || typeof grecaptcha === 'undefined') {
            resolve(''); // No reCAPTCHA configured, return empty token
            return;
        }
        
        grecaptcha.ready(function() {
            grecaptcha.execute(salon.recaptcha_site_key, {action: action})
                .then(function(token) {
                    console.log('[reCAPTCHA] Token generated for action:', action);
                    resolve(token);
                })
                .catch(function(error) {
                    console.error('[reCAPTCHA] Error generating token:', error);
                    resolve(''); // Fail gracefully
                });
        });
    });
}

/**
 * One-click booking forecast step behaviours:
 *
 *  1. Toggle the inline login form when the "Login" button is clicked.
 *  2. On slot card selection, update the hidden date/time/service/attendant
 *     inputs so the correct choice is submitted with the form.
 *  3. Activate the skip hidden-input when the "Continue as guest" /
 *     "I want different options" link is clicked, so the step class can
 *     detect the skip request.
 */
function sln_stepForecast($) {
    var $step = $('#salon-step-forecast');
    if (!$step.length) return;

    // --- 1. Slot card selection ----------------------------------------------

    /**
     * Sync the hidden inputs and the button's data-salon-data with the
     * currently selected card so the AJAX request carries all slot values.
     */
    function sln_updateForecastSlotData($step) {
        var $selected = $step.find('.js-sln-forecast-slot:checked');
        if (!$selected.length) return;

        var date        = $selected.data('date');
        var time        = $selected.data('time');
        var serviceId   = $selected.data('service-id');
        var attendantId = $selected.data('attendant-id');

        $step.find('#sln-forecast-date-input').val(date);
        $step.find('#sln-forecast-time-input').val(time);
        $step.find('#sln-forecast-service-input').val(serviceId);
        $step.find('#sln-forecast-attendant-input').val(attendantId);

        // Rebuild data-salon-data so the AJAX call carries all slot fields
        var $btn    = $step.find('#sln-forecast-submit');
        var current = $btn.closest('form').find('[name^="submit_"]').first().attr('name');
        var stepName = current ? current.replace('submit_', '') : 'forecast';

        var slotParams = 'sln_forecast_date='        + encodeURIComponent(date)
                       + '&sln_forecast_time='        + encodeURIComponent(time)
                       + '&sln_forecast_service_id='  + encodeURIComponent(serviceId)
                       + '&sln_forecast_attendant_id=' + encodeURIComponent(attendantId);

        $btn.attr('data-salon-data',
            'sln_step_page=' + stepName
            + '&submit_' + stepName + '=next'
            + '&' + slotParams
        );
    }

    // Initialise with the pre-selected (first) card on page load
    sln_updateForecastSlotData($step);

    $step.on('change', '.js-sln-forecast-slot', function () {
        var $card = $(this);
        // Highlight the selected card
        $step.find('.sln-forecast-cards__slot').removeClass('is-selected');
        $card.closest('.sln-forecast-cards__slot').addClass('is-selected');

        sln_updateForecastSlotData($step);
    });

    // --- 3. Skip button – enable the hidden skip input before submit ----------
    $step.on('click', '.js-sln-forecast-skip', function () {
        $step.find('.js-sln-forecast-skip-input').prop('disabled', false);
    });

    // --- 4. Enter key in the login fields should log in, not skip -------------
    // The prominent "Continue to booking" (guest) button is the first submit in
    // the form, so a bare Enter press would otherwise trigger the guest skip.
    // Route Enter from the login inputs to the Log In button instead.
    $step.on('keydown', '#sln_login_name, #sln_login_password', function (e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            e.preventDefault();
            $step.find('.sln-forecast-login__submit button').first().trigger('click');
        }
    });

    // --- 5. Progressive disclosure for the returning-customer login -----------
    // The login panel is visible by default (so it works without JS). Once
    // enhanced, collapse it behind the quiet "Returning customer? Log in" toggle
    // — unless there are login errors to show, in which case keep it open.
    var $login = $step.find('.sln-forecast-login');
    if ($login.length) {
        $login.addClass('is-enhanced');

        var $panel = $login.find('.sln-forecast-login__panel');
        var hasLoginError = $step.find('.sln-forecast__errors').length > 0;

        if (hasLoginError) {
            $login.addClass('is-login-open');
            $login.find('.js-sln-forecast-login-toggle').attr('aria-expanded', 'true');
        } else {
            $panel.hide();
        }
    }

    $step.on('click', '.js-sln-forecast-login-toggle', function () {
        var $container = $(this).closest('.sln-forecast-login');
        var $loginPanel = $container.find('.sln-forecast-login__panel');
        var willOpen = !$container.hasClass('is-login-open');

        $container.toggleClass('is-login-open', willOpen);
        $(this).attr('aria-expanded', willOpen ? 'true' : 'false');

        $loginPanel.stop(true, true).slideToggle(180, function () {
            if (willOpen) {
                $container.find('#sln_login_name').trigger('focus');
            }
        });
    });
}

function sln_stepSummary($) {
    var $form = $("#salon-step-summary");
    if (!$form.length) {
        return;
    }

    // Native form submit (e.g. Enter in a field without a dedicated handler) must go
    // through the AJAX step loader, not a full page POST that can drop booking state.
    $form.off("submit.slnSummaryStep").on("submit.slnSummaryStep", function (e) {
        // Only hijack the submit when AJAX booking is enabled. When AJAX is disabled
        // there is no AJAX submit handler, so calling preventDefault() here would
        // swallow the ONLY submit path and leave the summary "Complete" button dead.
        // In that case let the native full-page POST proceed unchanged.
        //
        // Primary guard: the explicit server-provided salon.ajax_enabled flag (never
        // infer the AJAX mode from DOM attributes — that fragility is what caused the
        // original regression). Secondary guard: the AJAX submit button must exist.
        var ajaxEnabled =
            typeof salon !== "undefined" && salon.ajax_enabled === "1";
        var $submit = $form.find('#sln-step-submit[data-salon-toggle="next"]');
        if (!ajaxEnabled || !$submit.length) {
            return;
        }
        e.preventDefault();
        if (!$submit.is(":disabled")) {
            $submit.trigger("click");
        }
        return false;
    });
}

var sln_stepLoadingInFlight = false;
function sln_loadStep($, data) {
    // IN-FLIGHT GUARD: ignore overlapping step submissions. Without this, a double-click on
    // "Next" / "Pay later" / "Back" (or a discount re-bind) fires parallel salonStep requests
    // whose responses race each other — risking duplicate bookings and corrupted wizard state.
    // The flag is cleared in the AJAX "complete" handler below (covers success, error, abort).
    if (sln_stepLoadingInFlight) {
        sln_debugLog("\u23f3 sln_loadStep ignored — a step request is already in progress");
        return;
    }
    sln_stepLoadingInFlight = true;

    var loadingMessage =
        '<div class="sln-loader-wrapper"><div class="sln-loader">Loading...</div></div>';
    let request_arr = {
        url: salon.ajax_url,
        method: "POST",
        dataType: "json",
        success: function (data) {
            // Check for error in response
            if (data && data.error) {
                var errorMsg = data.message || "An error occurred during the booking process.";
                if (data.debug) {
                    console.error("Server error:", data.debug);
                    if (data.trace) {
                        console.error("Stack trace:", data.trace);
                    }
                }
            $("#sln-notifications")
                .html('<div class="sln-alert sln-alert--problem">' + errorMsg + '</div>')
                .addClass("sln-notifications--active");
            return;
        }

        // CRITICAL FIX: Update client_id from response (Safari/Edge compatibility)
        // After customer login, WordPress creates a new session which changes PHPSESSID
        // The server returns the client_id in the response so we can update it
        // This ensures subsequent AJAX requests use the correct identifier
        // Fixes "blank page with 0" issue after login on Safari/Edge
        if (data.client_id) {
            var currentStorage = sln_getClientState().storage;
            sln_setClientState(data.client_id, currentStorage);
            
            sln_debugLog("✅ Client ID updated from server response", {
                client_id: data.client_id,
                storage: currentStorage
            });
        }
        
        // Log debug info from backend if available
        if (data.debug) {
            sln_debugLog("📡 Backend Debug Info", data.debug);
        }

        if (typeof data.redirect != "undefined") {
                window.location.href = data.redirect;
            } else {
                $("#sln-salon-booking").replaceWith(data.content);
                salon.ajax_nonce = data.nonce;
                $("html, body").animate(
                    {
                        scrollTop: $("#sln-salon-booking").offset().top,
                    },
                    700
                );
                // Mark that the upcoming step init is running on a freshly
                // AJAX-rendered step. Its server-side intervals are up to date,
                // so sln_stepDate() can skip the redundant init-time validate()
                // (a second full availability computation). Reset by the consumer.
                window.__slnStepFromAjax = true;
                sln_init($);
                $("div#sln-notifications")
                    .html("")
                    .removeClass("sln-notifications--active");
                
                // Trigger event for add-ons to hook into step transitions
                $(document).trigger('sln.booking.step_loaded', [data]);
            }
        },
        error: function (xhr, status, error) {
            console.error("AJAX Error - Status:", status);
            console.error("AJAX Error - Error:", error);
            console.error("AJAX Response:", xhr.responseText);
            console.error("HTTP Status Code:", xhr.status);

            var errorMsg = "An error occurred during the booking process. ";

            if (xhr.status === 0) {
                errorMsg += "No response from server. Please check your internet connection.";
            } else if (xhr.status === 429) {
                errorMsg = "Too many requests in a short time. Please wait 1\u20132 minutes and try again.";
            } else if (xhr.status === 500) {
                errorMsg += "Server error occurred. Please try again or contact support.";
            } else if (xhr.status === 404) {
                errorMsg += "Booking service not found. Please refresh the page and try again.";
            } else if (xhr.status === 403) {
                errorMsg += "Access denied. Please refresh the page and try again.";
            } else if (xhr.responseText === "0" || xhr.responseText === "") {
                errorMsg += "Server returned an empty response. This may be due to a configuration issue or your session may have expired. Please refresh the page and try again, or contact support if the problem persists.";
            } else {
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.message) {
                        errorMsg = response.message;
                    } else {
                        errorMsg += "Please try again. (Error code: " + xhr.status + ")";
                    }
                } catch (e) {
                    errorMsg += "Please try again. (Error code: " + xhr.status + ")";
                }
            }

            $("#sln-notifications")
                .html('<div class="sln-alert sln-alert--problem">' + errorMsg + '</div>')
                .addClass("sln-notifications--active");

            $("html, body").animate(
                {
                    scrollTop: $("#sln-notifications").offset().top - 50,
                },
                500
            );
        },
        complete: function () {
            // Release the in-flight guard and make sure no submit/pay button is left stuck
            // in a loading/disabled state, regardless of success, error, or timeout.
            sln_stepLoadingInFlight = false;
            $(".sln-pay-btn--loading").removeClass("sln-pay-btn--loading");
            // Exception: a date step with no available dates keeps "Next" disabled
            // (see slnUpdateNoDatesState()).
            if (!$("#salon-step-date").hasClass("sln-no-dates")) {
                $("#sln-step-submit")
                    .attr("disabled", false)
                    .parent()
                    .removeClass("sln-btn--disabled");
            }
        },
    };
    if (data instanceof FormData) {
        data.append("action", "salon");
        data.append("method", "salonStep");
        data.append("security", salon.ajax_nonce);
        request_arr["processData"] = false;
        request_arr["contentType"] = false;
    } else {
        data += "&action=salon&method=salonStep&security=" + salon.ajax_nonce;
    }
    
    // CRITICAL: Ensure client_id is included in request data
    // This maintains booking context across AJAX requests, especially critical for:
    // - Safari with ITP (Intelligent Tracking Prevention)
    // - Mobile browsers with restricted storage
    // - Sessions that change (e.g., after login)
    data = sln_ensureClientIdInData(data);
    
    // Include debug parameter if debug mode is enabled
    if (sln_isDebugMode()) {
        if (data instanceof FormData) {
            data.append('sln_debug', '1');
        } else if (typeof data === 'string') {
            data += '&sln_debug=1';
        }
    }
    
    // Get reCAPTCHA token before submitting (async)
    sln_getRecaptchaToken('booking_submit').then(function(token) {
        // Add reCAPTCHA token to data if available
        if (token) {
            if (data instanceof FormData) {
                data.append('recaptcha_token', token);
            } else {
                data += '&recaptcha_token=' + encodeURIComponent(token);
            }
        }
        
        request_arr["data"] = data;
        
        // Debug: Log AJAX request details
        sln_debugLog("📤 AJAX Request Sent", {
            client_id: sln_getClientState().id,
            storage: sln_getClientState().storage,
            has_client_id_in_request: (typeof data === 'string' && data.indexOf('sln_client_id=') !== -1) || 
                                      (data instanceof FormData && data.has('sln_client_id')),
            url: salon.ajax_url,
            localStorage_client_id: localStorage.getItem('sln_client_id'),
            cookie_client_id: document.cookie.split('; ').find(row => row.startsWith('sln_client_id='))
        });
        
        $("#sln-notifications")
            .html(loadingMessage)
            .addClass("sln-notifications--active");
        $.ajax(request_arr);
    });
}

function sln_updateDatepickerTimepickerSlots($, intervals, bookingId) {
    $("[data-ymd]").addClass("disabled");
    let element = $(`#sln-booking-id-resch-${bookingId}`);
    //for active timeslot to stay
    if (!element.length) {
        var datetimepicker = $(".sln_timepicker div").data("datetimepicker");
    } else {
        var datetimepicker = element
            .find(".sln_timepicker div")
            .data("datetimepicker");
    }

    if (datetimepicker == undefined) {
        var timeElement = document.getElementById('_sln_booking_time');
        var DtTime = timeElement ? timeElement.value : '';
    } else {
        var DtHours = datetimepicker.viewDate.getUTCHours();
        DtHours = DtHours >= 10 ? DtHours : "0" + DtHours;
        var DtMinutes = datetimepicker.viewDate.getUTCMinutes();
        DtMinutes = DtMinutes >= 10 ? DtMinutes : "0" + DtMinutes;
        var DtTime = DtHours + ":" + DtMinutes;
    }

    $.each(intervals.dates, function (key, value) {
        $('.day[data-ymd="' + value + '"]').removeClass("disabled");
    });
    $(".day[data-ymd]").removeClass("full");
    if (intervals.fullDays !== undefined) {
        $.each(intervals.fullDays, function (key, value) {
            //console.log(value);
            $('.day[data-ymd="' + value + '"]').addClass("disabled full");
        });
    }

    $.each(intervals.times, function (key, value) {
        $('.minute[data-ymd="' + value + '"]').removeClass("disabled");
    });
    $(".minute").removeClass("active");
    $('.minute[data-ymd="' + DtTime + '"]').addClass("active");
}

function sln_updateDebugDate($, debugLog) {
    $(".day").removeAttr("title");
    if (debugLog) {
        function show_debug_day_info() {
            $($(this).find(".sln-debug-day-info")).show(0);
        }
        function hide_debug_day_info() {
            $($(this).find(".sln-debug-day-info")).hide(0);
        }
        $(".day").hover(show_debug_day_info, hide_debug_day_info);
        $(".day").append(
            '<div class="sln-debug-day-info">The day out of the booking time range</div>'
        );
        $(".sln-debug-day-info").hide(0);
        $.each(debugLog, function (key, value) {
            if (value == "free") {
                $('.day[data-ymd="' + key + '"] .sln-debug-day-info').remove();
                return;
            }
            $('.day[data-ymd="' + key + '"] .sln-debug-day-info')
                .html(value)
                .hide(0);
        });
        // $( '.sln-debug-day-info' ).hide(0);
    }
}

/**
 * Write the clicked calendar day into sln[date] and the date/time label.
 */
function sln_onDateStepDayClick($, cell) {
    if ($(cell).hasClass("disabled")) {
        return;
    }
    var datetimepicker = $(".sln_datepicker div").data("datetimepicker");
    datetimepicker =
        datetimepicker === undefined
            ? $(".sln_datepicker input").data("datetimepicker")
            : datetimepicker;
    if (!datetimepicker) {
        return;
    }

    var dateObj = $.fn.datetimepicker.DPGlobal.parseDate(
        $(cell).attr("data-ymd"),
        datetimepicker.format,
        datetimepicker.language,
        datetimepicker.formatType
    );
    var formattedDate = $.fn.datetimepicker.DPGlobal.formatDate(
        dateObj,
        datetimepicker.format,
        datetimepicker.language,
        datetimepicker.formatType
    );
    var dateString = dateObj.toLocaleDateString(
        datetimepicker.language.replace("_", "-"),
        {
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
            timeZone: "UTC",
        }
    );
    $("input[name='sln[date]']").val(formattedDate);
    dateString =
        dateString + " |" + $("#sln_timepicker_viewdate").text().split("|")[1];
    $("#sln_timepicker_viewdate").text(dateString);
}

function sln_stepDate($) {
    var isValid;
    var items = {
        intervals: $("#salon-step-date").data("intervals"),
        debugDate: $("#salon-step-date").data("debug"),
        booking_id: $("#salon-step-date").data("booking_id"),
    };
    var updateFunc = function () {
        sln_updateDatepickerTimepickerSlots(
            $,
            items.intervals,
            items.booking_id
        );
        sln_updateDebugDate($, items.debugDate);
        // Nothing can be booked, so no day should look selected. The picker marks
        // its current day again on every render (e.g. when changing month).
        if (slnHasNoDates(items.intervals)) {
            $("#salon-step-date .datetimepicker-days .day.active").removeClass("active");
        }
    };
    
    // CRITICAL FIX: Refresh available dates on page load to handle backend changes
    // This ensures dates are fresh even if HTML page is cached
    function refreshAvailableDatesOnLoad() {
        var form = $("#salon-step-date").closest("form");
        if (!form.length) return;
        var currentDate = form.find("input[name='sln[date]']").val();
        if (!currentDate) {
            return;
        }
        
        var data = form.serialize();
        
        // FIX RISCHIO #1: Garantire che timezone sia sempre incluso nella richiesta AJAX
        // Problema: CheckDate.php ritorna intervals vuoto se manca timezone
        // Soluzione: Aggiungere sempre timezone dell'utente se non presente nel form
        if (data.indexOf('customer_timezone') === -1) {
            try {
                // Ottieni timezone del browser dell'utente
                var userTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (userTimezone) {
                    data += "&sln[customer_timezone]=" + encodeURIComponent(userTimezone);
                }
            } catch (e) {
                // Fallback silenzioso se Intl non supportato (browser molto vecchi)
                console.warn('[Salon] Could not detect user timezone:', e);
            }
        }
        
        data += "&action=salon&method=checkDate&security=" + salon.ajax_nonce;
        
        $.ajax({
            url: salon.ajax_url,
            data: data,
            method: "POST",
            dataType: "json",
            success: function (response) {
                if (response.success && response.intervals) {
                    // Update intervals with fresh data from server
                    items.intervals = response.intervals;
                    $("#salon-step-date").data("intervals", response.intervals);
                    // Refresh the calendar UI
                    updateFunc();
                    
                    // Trigger event per altri script (es. salon-time-filter.js)
                    $(document).trigger('sln:intervals:refreshed', {
                        intervals: response.intervals,
                        timestamp: new Date()
                    });
                } else if (response.success && !response.intervals) {
                    // Response OK ma intervals mancante - warning in console
                    console.warn('[Salon] AJAX refresh received empty intervals. Using cached data.');
                }
            },
            error: function (xhr, status, error) {
                // Log error per debugging ma fail silently per UX
                console.warn('[Salon] AJAX refresh failed:', status, error);
                // Continua usando dati cached dall'HTML
            }
        });
    }
    
    // Keep init flow deterministic: validate() (called at step init) is the
    // only source of truth for first render of dates+times.
    // refreshAvailableDatesOnLoad();
    var debounce = function (fn, delay) {
        var inDebounce;
        return function () {
            var context = this;
            var args = arguments;
            clearTimeout(inDebounce);
            inDebounce = setTimeout(function () {
                return fn.apply(context, args);
            }, delay);
        };
    };

    $(document).ready(function () {
        var oldMousePosition = [0, false];
        $("#sln-debug-sticky-panel .sln-debug-move").mousedown(function (e) {
            oldMousePosition[0] = e.clientY;
            oldMousePosition[1] = true;
        });
        $("body").mousemove(function (e) {
            if (true === oldMousePosition[1]) {
                var heightElem = $("#sln-debug-div").height();
                $("#sln-debug-div").animate(
                    { height: heightElem + oldMousePosition[0] - e.clientY },
                    0
                );
                oldMousePosition[0] = e.clientY;
            }
        });
        $("body").mouseup(function (e) {
            oldMousePosition[1] = false;
        });

        $("#sln-debug-sticky-panel #disable-debug-table").click(function () {
            if (confirm("Debug table will be disable.")) {
                $("input[name='sln[debug]']").val(0);
                $("#sln-debug-div").hide();
                validate(this, false);
                delete items.debugDate;
            }
        });
        var oldOpenDebugPopup = null;
        $("#sln-debug-table").each(function (iter, elem) {
            elem = $(elem);
            $(elem.find(".sln-debug-time")).click(function (e) {
                if (oldOpenDebugPopup) {
                    oldOpenDebugPopup.hide();
                    oldOpenDebugPopup = null;
                }
                $(window).click(function (closeEvent) {
                    if (e.timeStamp != closeEvent.timeStamp) {
                        oldOpenDebugPopup.hide();
                        $(window).off("click");
                    }
                });
                var popup = (oldOpenDebugPopup = $(
                    $(this).parent().find(".sln-debug-popup")
                ));
                var mousePosition = [
                    e.clientX,
                    $(this).position().top + $("#sln-debug-div").scrollTop(),
                ];
                if (mousePosition[0] + popup.width() > $(window).width()) {
                    mousePosition[0] -=
                        popup.width() - ($(window).width() - mousePosition[0]);
                }
                popup
                    .show()
                    .css({ top: mousePosition[1], left: mousePosition[0] });
            });

            $(".sln-debug-popup").hide();
        });
    });
    var func = debounce(updateFunc, 200);
    func();
    // Namespaced + .off() first: sln_stepDate() re-runs on every AJAX date-step load, so a
    // plain .on() would stack duplicate handlers and fire checkDate multiple times per event.
    $("body").off("sln_date.slnDateFunc").on("sln_date.slnDateFunc", func);
    // Day clicks write the picked date into sln[date] and the "date | time" label.
    // Bound once on document in the CAPTURE phase so it (a) survives the picker
    // re-rendering its day cells on every click and (b) still runs before the
    // picker's own handler detaches the clicked cell. It used to be bound to the
    // cells on "sln_date", which only fires after a successful check: after one
    // rejected slot the redrawn cells had no handler, sln[date] stopped changing
    // and every later click re-checked the same rejected date, locking the
    // calendar until the page was reloaded.
    if (!window.slnDateDayClickBound) {
        window.slnDateDayClickBound = true;
        document.addEventListener("click", function (e) {
            var cell = e.target && e.target.closest
                ? e.target.closest("#salon-step-date .datetimepicker-days td.day")
                : null;
            if (cell) {
                sln_onDateStepDayClick($, cell);
            }
        }, true);
    }

    // Holds the in-flight validate() XHR so it can be aborted when a newer
    // request starts (e.g. user changes date while a check is in progress).
    var validateXhr = null;
    // Day ("Y-m-d") of the latest checkDate request sent.
    var lastRequestedYmd = null;

    // Debounce timer for validate() — prevents a burst of checkDate AJAX
    // requests when the user rapidly taps through calendar dates, which can
    // exhaust server/CDN rate limits and trigger HTTP 429 responses.
    var validateDebounceTimer = null;
    // Guard to avoid infinite auto-retry loops when intervals contain dates
    // but no time slots for the current date.
    var autoRetryEmptyTimes = false;
    // Returns the date-calendar's datetimepicker instance (inline div, with an
    // input fallback for non-inline layouts).
    function slnGetDatePicker() {
        var dp = $(".sln_datepicker div").data("datetimepicker");
        return dp === undefined
            ? $(".sln_datepicker input").data("datetimepicker")
            : dp;
    }

    // Converts a hidden-field date value to canonical "Y-m-d".
    // The hidden field holds a LOCALIZED string (e.g. "19 Cze 2026"), while the
    // server returns availability dates as "2026-06-19". Comparing the two raw
    // strings is always unequal, so any code that needs to match the selected
    // day against server dates must normalize through here first.
    function slnDateToYmd(dateStr) {
        if (!dateStr) return "";
        if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return dateStr;
        var dp = slnGetDatePicker();
        if (!dp) return dateStr;
        try {
            var d = $.fn.datetimepicker.DPGlobal.parseDate(
                dateStr,
                dp.format,
                dp.language,
                dp.formatType
            );
            var m = d.getUTCMonth() + 1;
            var day = d.getUTCDate();
            return (
                d.getUTCFullYear() +
                "-" +
                (m < 10 ? "0" + m : m) +
                "-" +
                (day < 10 ? "0" + day : day)
            );
        } catch (e) {
            return dateStr;
        }
    }

    // Converts a time to "HH:MM". With the 12-hour format the server first renders
    // the hidden field as "3:00pm", but its available times are always "15:00".
    function slnTimeToHm(time) {
        var m = /^\s*(\d{1,2}):(\d{2})\s*([ap])?/i.exec(time || "");
        if (!m) return "";
        var hours = parseInt(m[1], 10);
        if (m[3]) {
            hours = (hours % 12) + (m[3].toLowerCase() === "p" ? 12 : 0);
        }
        return (hours < 10 ? "0" : "") + hours + ":" + m[2];
    }

    // Applies a canonical "Y-m-d" date to the WHOLE date UI at once: the hidden
    // sln[date] field, the calendar's active day, and the human-readable label.
    // Used when code changes the selected day programmatically (e.g. auto-retry)
    // so the visible calendar can never disagree with the value that is actually
    // submitted to the server.
    function slnApplyDateToUI(ymd) {
        if (!ymd) return;
        var parts = ymd.split("-");
        if (parts.length !== 3) return;
        var dateObj = new Date(
            Date.UTC(
                parseInt(parts[0], 10),
                parseInt(parts[1], 10) - 1,
                parseInt(parts[2], 10)
            )
        );
        var dp = slnGetDatePicker();
        if (!dp) return;
        // Hidden field stays in the picker's localized display format, exactly
        // like a manual day selection — keeps the value consistent everywhere.
        $("input[name='sln[date]']").val(
            $.fn.datetimepicker.DPGlobal.formatDate(
                dateObj,
                dp.format,
                dp.language,
                dp.formatType
            )
        );
        // Move the calendar's selected/active day. setUTCDate() re-renders the
        // calendar but does NOT fire changeDay, so this won't re-trigger validate().
        dp.setUTCDate(dateObj);
        // Refresh the label's date portion, preserving the existing time portion.
        var dateString = dateObj.toLocaleDateString(
            dp.language.replace("_", "-"),
            {
                weekday: "long",
                year: "numeric",
                month: "long",
                day: "numeric",
                timeZone: "UTC",
            }
        );
        var existing = $("#sln_timepicker_viewdate").text();
        var timePart =
            existing.indexOf("|") !== -1 ? " |" + existing.split("|")[1] : "";
        $("#sln_timepicker_viewdate").text(dateString + timePart);
    }

    // The customer picked a day with no bookable time: stay on that day, show
    // a notice, render an empty time list and keep "Next" disabled.
    function showNoSlotsForSelectedDay(data) {
        autoRetryEmptyTimes = false;
        var noSlotsMsg =
            typeof salon !== "undefined" && salon.txt_no_slots_for_day
                ? salon.txt_no_slots_for_day
                : "No available time slots for this day. Please choose another date.";
        var noSlotsBox = $(
            '<div class="sln-alert sln-alert--problem"></div>'
        ).text(noSlotsMsg);
        $("#sln-notifications")
            .html("")
            .addClass("sln-notifications--active")
            .append(noSlotsBox);
        $("#sln-debug-notifications")
            .html("")
            .addClass("sln-notifications--active")
            .append(noSlotsBox.clone());
        $("#sln-step-submit")
            .attr("disabled", true)
            .parent()
            .addClass("sln-btn--disabled");
        isValid = false;
        sln_renderAvailableTimeslots($, data);
        $("body").trigger("sln_date");
        $("input[name='sln[time]']").val("");
    }

    // isAutomatic: only for the background check on step init. It shows no loading
    // UI and may move the form to the suggested day. A check started by the
    // customer never may, even if it comes first and replaces the automatic one.
    function validate(obj, autosubmit, isAutomatic) {
        // Apply the loading overlay immediately on every user-triggered call so
        // the calendar is grayed out the instant the day is clicked. Without
        // this, the datetimepicker library rebuilds its HTML on click (erasing
        // all custom "disabled" classes), and the re-application of disabled
        // states via func() only happens ~200 ms later — causing a visible
        // flash where all dates briefly appear available.
        // Skip on the automatic (silent background) check.
        if (!isAutomatic) {
            $(".datetimepicker.sln-datetimepicker").addClass("sln-calendar-loading");
            // Block "Next" from the click on: the previous day's result may still
            // be on screen (and enabled) during the 400 ms debounce below.
            $("#sln-step-submit")
                .attr("disabled", true)
                .parent()
                .addClass("sln-btn--disabled");
        }
        // Debounce: cancel any pending call and wait 400 ms of inactivity
        // before actually firing the request. This collapses rapid date
        // changes (e.g. browsing Mon → Tue → Wed) into a single AJAX call.
        clearTimeout(validateDebounceTimer);
        validateDebounceTimer = setTimeout(function () {
            validateImmediate(obj, autosubmit, isAutomatic);
        }, 400);
    }

    function validateImmediate(obj, autosubmit, isAutomatic) {
        // Abort any in-flight checkDate request before starting a new one.
        // Without this, rapidly changing dates fires concurrent AJAX calls
        // that can trigger HTTP 429 (Too Many Requests) on rate-limited
        // servers and causes the last response to unpredictably win.
        if (validateXhr && validateXhr.readyState !== 4) {
            validateXhr.abort();
        }

        var silentLoad = !!isAutomatic;

        // The day this request checks. Its response is only valid for this day:
        // if the customer picks another day before it returns, the response is
        // stale and must not paint its times under the new day.
        var requestedYmd = slnDateToYmd($("input[name='sln[date]']").val());
        var isStale = function () {
            return slnDateToYmd($("input[name='sln[date]']").val()) !== requestedYmd;
        };
        // Dropping a stale response is only safe if the current day has its own
        // check coming. Re-clicking the day the picker already holds changes
        // sln[date] without firing changeDay, so no check would follow and the
        // step would stay locked: queue one. Never submit it automatically: the
        // customer pressed "Next" for the previous day, not for this one.
        var recheckIfNeeded = function () {
            if (slnDateToYmd($("input[name='sln[date]']").val()) !== lastRequestedYmd) {
                validate(obj, false);
            }
        };
        lastRequestedYmd = requestedYmd;

        var form = $(obj).closest("form");
        var validatingMessage =
            '<div class="sln-alert sln-alert--wait">' +
            salon.txt_validating +
            "</div>";
        var data = form.serialize();
        
        // CRITICAL FIX: Extract critical fields that may be disabled during validation
        // serialize() excludes disabled fields, causing data loss on Safari and mobile browsers
        var criticalData = sln_extractCriticalBookingFields(form);
        if (criticalData) {
            data += '&' + criticalData;
        }
        
        data += "&action=salon&method=checkDate&security=" + salon.ajax_nonce;
        
        if (!silentLoad) {
            // Prevent flickering: Add loading class to make all dates look unavailable during AJAX
            $(".datetimepicker.sln-datetimepicker").addClass("sln-calendar-loading");
            
            // UX improvement: Show progress bar in time slots box during validation
            var timeSlotBox = $(".datetimepicker-minutes table tr td");
            if (timeSlotBox.length) {
                timeSlotBox.html('<div class="sln-loader">' + salon.txt_validating + '</div>');
            }
            
            // UX improvement: Disable submit button during validation (no spinner)
            $("#sln-step-submit")
                .attr("disabled", true)
                .parent()
                .addClass("sln-btn--disabled");
            
            $("#sln-notifications")
                .addClass("sln-notifications--active")
                .append(validatingMessage);
            $("#sln-debug-notifications")
                .addClass("sln-notifications--active")
                .html(validatingMessage);
            $("#sln-debug-div").css("overflow-y", "hidden").scrollTop(0);
        }

        validateXhr = $.ajax({
            url: salon.ajax_url,
            data: data,
            method: "POST",
            dataType: "json",
            success: function (data) {
                // A newer day was picked while this check was running: drop the
                // response (the newer day's own check is queued or in flight).
                if (isStale()) {
                    recheckIfNeeded();
                    return;
                }
                // The initial silent check must keep the errors the server rendered
                // with the step (e.g. why the submitted day was rejected).
                var $oldAlerts = $(".sln-alert");
                if (silentLoad) {
                    $oldAlerts = $oldAlerts.not(".sln-alert--general");
                }
                $oldAlerts.remove();
                // No date at all can be booked: say so and stop here, before an
                // autosubmit can send the placeholder date and time. This must come
                // before the suggested day below, which is only a placeholder here.
                if (slnHasNoDates(data.intervals)) {
                    $("#sln-notifications, #sln-debug-notifications")
                        .html("")
                        .removeClass("sln-notifications--active");
                    $("#sln-debug-div").css("overflow-y", "scroll");
                    isValid = false;
                    autoRetryEmptyTimes = false;
                    bindIntervals(data.intervals);
                    if (data.debug) {
                        bindDebugTimeLog(data.debug.times);
                    }
                    return;
                }
                // For an unavailable day the server answers "success" with the
                // times of the NEAREST open day (suggestedDate). Those times
                // must never be shown under the day the customer picked.
                var suggestedYmd = data.success && data.intervals
                    ? data.intervals.universalSuggestedDate
                    : null;
                if (suggestedYmd && requestedYmd && suggestedYmd !== requestedYmd) {
                    if (silentLoad) {
                        // Initial automatic load: open the form on the suggested day.
                        slnApplyDateToUI(suggestedYmd);
                        requestedYmd = lastRequestedYmd = suggestedYmd;
                    } else {
                        // Keep the fresh calendar (dates/full days) but no times.
                        var noTimes = $.extend({}, data, {
                            intervals: $.extend({}, data.intervals, { times: {} }),
                        });
                        bindIntervals(noTimes.intervals);
                        showNoSlotsForSelectedDay(noTimes);
                        return;
                    }
                }
                if (!data.success) {
                    var alertBox = $(
                        '<div class="sln-alert sln-alert--problem"></div>'
                    );
                    $(data.errors).each(function () {
                        alertBox.append("<p>").html(this);
                    });
                    $("#sln-notifications").html("").append(alertBox);
                    $("#sln-debug-notifications").html("").append(alertBox);
                    isValid = false;
                } else {
                    $("#sln-step-submit")
                        .attr("disabled", false)
                        .parent()
                        .removeClass("sln-btn--disabled");
                    $("#sln-notifications")
                        .html("")
                        .removeClass("sln-notifications--active");
                    $("#sln-debug-notifications")
                        .html("")
                        .removeClass("sln-notifications--active");
                    $("#sln-debug-div").css("overflow-y", "scroll");
                    isValid = true;
                }
                if (data.success) {
                    bindIntervals(data.intervals);
                    if (data.debug) {
                        bindDebugTimeLog(data.debug.times);
                    }
                    var intervalDates = data.intervals && data.intervals.dates
                        ? Object.values(data.intervals.dates)
                        : [];
                    var intervalTimes = data.intervals && data.intervals.times
                        ? Object.values(data.intervals.times)
                        : [];
                    if (
                        !autoRetryEmptyTimes &&
                        intervalDates.length > 0 &&
                        intervalTimes.length === 0
                    ) {
                        if (silentLoad) {
                            // INITIAL automatic load only: open the form on a day that
                            // actually has bookable slots instead of an empty time
                            // picker. We deliberately do NOT do this for an explicit
                            // user click — auto-jumping would hijack the day the
                            // customer just selected (and trap them, unable to inspect
                            // or keep that day).
                            autoRetryEmptyTimes = true;
                            // intervalDates are canonical "Y-m-d" but the hidden field
                            // is a localized string ("19 Cze 2026"), so normalize before
                            // comparing — otherwise the "skip current day" check never
                            // matches and we could bounce to an arbitrary day.
                            var currentYmd = slnDateToYmd($("input[name='sln[date]']").val());
                            var retryDate = intervalDates.find(function(d) { return d !== currentYmd; });
                            if (!retryDate) { retryDate = intervalDates[0]; }
                            // Move the calendar, label AND hidden field together so the
                            // visible date always matches what is submitted.
                            slnApplyDateToUI(retryDate);
                            $("input[name='sln[time]']").val("");
                            validateImmediate(obj, false);
                            return;
                        }
                        // USER explicitly picked this day and it has no bookable slots.
                        // Respect the choice: stay on the selected day and show a clear
                        // notice, rather than silently jumping to a different date.
                        showNoSlotsForSelectedDay(data);
                        return;
                    }
                    autoRetryEmptyTimes = false;
                    // Preserve the user's current time selection if it is still a
                    // valid slot in the freshly validated times. Without this, the
                    // initial (silent) checkDate response would race the user's first
                    // click and force the selection back to the first available slot.
                    // Fall back to the first available slot only when there is no
                    // valid current selection.
                    var availableTimes = Object.values(data.intervals.times);
                    var currentTimeValue = slnTimeToHm($("input[name='sln[time]']").val());
                    var timeValue =
                        currentTimeValue && availableTimes.indexOf(currentTimeValue) !== -1
                            ? currentTimeValue
                            : availableTimes[0] || "";
                    var hours = parseInt(timeValue, 10) || 0;
                    var datetimepicker = $(".sln_timepicker div").data(
                        "datetimepicker"
                    );
                    datetimepicker.viewDate.setUTCHours(hours);
                    var minutes =
                        parseInt(
                            timeValue.substr(timeValue.indexOf(":") + 1),
                            10
                        ) || 0;
                    datetimepicker.viewDate.setUTCMinutes(minutes);
                    sln_renderAvailableTimeslots($, data);
                    $("body").trigger("sln_date");
                    $("input[name='sln[time]']").val(timeValue);
                    // Only now, with the new times applied, and only for the time the
                    // customer had chosen. Otherwise they see the new one first.
                    if (autosubmit && timeValue && timeValue === currentTimeValue) {
                        submit();
                    }
                } else {
                    // Keep last valid intervals/times in UI when validation fails.
                    autoRetryEmptyTimes = false;
                    if (slnHasNoDates(items.intervals)) {
                        slnUpdateNoDatesState();
                    }
                }
            },
            error: function (xhr, status) {
                // Aborted requests are intentional (a newer validate() is
                // already in flight) — skip any UI update for them.
                if (status === "abort") {
                    return;
                }
                if (isStale()) {
                    recheckIfNeeded();
                    return;
                }
                $(".sln-alert").remove();
                var msg = xhr.status === 429
                    ? "Too many requests. Please wait a moment, then select your date again."
                    : "Could not check availability. Please try again.";
                var alertBox = $('<div class="sln-alert sln-alert--problem"></div>').text(msg);
                $("#sln-notifications")
                    .html("")
                    .addClass("sln-notifications--active")
                    .append(alertBox);
                // Re-enable the submit button so the user can retry after a transient
                // network / 429 failure (previously it stayed disabled = stuck).
                $("#sln-step-submit")
                    .attr("disabled", false)
                    .parent()
                    .removeClass("sln-btn--disabled");
                isValid = false;
                if (slnHasNoDates(items.intervals)) {
                    slnUpdateNoDatesState();
                }
            },
            complete: function (xhr, status) {
                // Always remove the calendar loading overlay once the request
                // settles (success, error, or timeout).  Previously this only
                // happened inside success(), so any network failure or 429
                // left sln-calendar-loading applied indefinitely, freezing
                // the calendar and preventing further date selections.
                // Exception: aborted requests — aborting means a newer
                // validate() call has already re-applied sln-calendar-loading
                // and must not have it removed prematurely.
                // Same for a stale response: the newer day's check owns the overlay.
                if (status !== "abort" && !isStale()) {
                    $(".datetimepicker.sln-datetimepicker").removeClass("sln-calendar-loading");
                }
            },
        });
    }

    $("#close-debug-table").click(function () {
        $("#sln-debug-div").hide();
    });

    function slnHasNoDates(intervals) {
        return !!(
            intervals &&
            intervals.dates &&
            !Object.keys(intervals.dates).length
        );
    }

    // With no bookable date the pickers only hold a placeholder (e.g. today at
    // 00:40). Show a message instead of it and block "Next"; undo both as soon as
    // there are dates again.
    function slnUpdateNoDatesState() {
        var noDates = slnHasNoDates(items.intervals);
        var $form = $("#salon-step-date");

        $form.toggleClass("sln-no-dates", noDates);
        $form.find(".sln-no-dates-notice").remove();
        $form.find("#sln_timepicker_viewdate, .sln_timepicker").toggle(!noDates);
        $("#sln_time").attr("disabled", noDates);
        $("#sln-step-submit")
            .attr("disabled", noDates)
            .parent()
            .toggleClass("sln-btn--disabled", noDates);

        if (noDates) {
            $('<div class="sln-alert sln-alert--paddingleft sln-alert--problem sln-no-dates-notice" role="status"></div>')
                .text(
                    salon.txt_no_dates ||
                    "No dates are currently available for your selection. Please change your selection or contact us."
                )
                .insertBefore($form.find("#sln_timepicker_viewdate"));
        }
    }

    function bindIntervals(intervals) {
        items.intervals = intervals;
        $("#salon-step-date").data("intervals", intervals);
        func();
        // putOptions($("#sln_date"), intervals.suggestedDate);
        // putOptions($("#sln_time"), intervals.suggestedTime);

        slnUpdateNoDatesState();
    }

    function bindDebugTimeLog(debugLog) {
        $(".sln-debug-time-slote").each(function (iter, element) {
            var time = $($(element).find(".sln-debug-time p")).text();
            var timeSlot = $(element);
            $(timeSlot.find(".sln-debug-time p")).attr("title", "");
            $(timeSlot.find(".sln-debug-time")).removeClass(
                "sln-debug--failed"
            );
            $(timeSlot.find(".sln-debug-popup")).html("");
            var firstFaild = "";
            for (const [ruleName, ruleValue] of Object.entries(
                debugLog[time]
            )) {
                if (false === ruleValue) {
                    if ("" === firstFaild) {
                        firstFaild = ruleName;
                    }
                    $("<p>" + ruleName + "</p>")
                        .appendTo(timeSlot.find(".sln-debug-popup"))
                        .addClass("sln-debug--failed");
                } else {
                    $("<p>" + ruleName + "</p>").appendTo(
                        timeSlot.find(".sln-debug-popup")
                    );
                }
            }
            if ("" !== firstFaild) {
                $(timeSlot.find(".sln-debug-time p")).attr("title", firstFaild);
                $(timeSlot.find(".sln-debug-time")).addClass(
                    "sln-debug--failed"
                );
            }
        });
    }

    slnUpdateNoDatesState();

    function putOptions(selectElem, value) {
        selectElem.val(value);
    }

    function submit() {
        if (salon.ajax_enabled === "1")
            sln_loadStep(
                $,
                $("#salon-step-date").serialize() +
                "&" +
                $("#sln-step-submit").data("salon-data")
            );
        else $("#sln-step-submit").trigger("click");
    }

    $(".sln_datepicker div").on("changeDay", function () {
        validate(this, false);
    });
    // Without AJAX, a validated date must fall through to the native submit:
    // submit() re-clicks the button so its name/value reaches the server.
    $("#salon-step-date").on("submit", function () {
        if (!isValid) {
            validate(this, true);
            return false;
        }
        if (salon.ajax_enabled !== "1") {
            return true;
        }
        submit();
        return false;
    });

    function dateStepResize() {
        if ($("#sln-salon.sln-step-date").length) {
            var offset = $("#sln-salon.sln-step-date").offset(),
                newOffsetLeft = offset.left - 18,
                elWidth = $("#sln-salon.sln-step-date").outerWidth(),
                wWidth = $(window).width(),
                wHeight = $(window).height();
            if (wWidth < wHeight) {
                if (elWidth <= 340) {
                    $("#sln-salon.sln-step-date").attr(
                        "style",
                        "min-width: calc(100vw - 36px); transform: translateX(-" +
                        newOffsetLeft +
                        "px);"
                    );
                }
            } else {
                $("#sln-salon.sln-step-date").attr("style", "");
            }
        }
    }
    dateStepResize();
    // Namespaced + .off() first: sln_stepDate() re-runs on every AJAX date-step load.
    $(window).off("resize.slnDateStep").on("resize.slnDateStep", function () {
        dateStepResize();
    });
    $("#sln_time").css("position", "absolute").css("opacity", "0");
    function sln_timeScroll() {
        var dateTable = $(".datetimepicker-days"),
            timeTable = $("#sln_time"),
            //originalHeight = timeTable.outerHeight(true),
            originalHeight = timeTable.prop("scrollHeight"),
            otherHeight = $(".datetimepicker-days").outerHeight(true),
            timeTableHeight =
                otherHeight -
                $("#sln_timepicker_viewdate").outerHeight(true) -
                30;
        if (originalHeight > timeTableHeight) {
            timeTable
                .css("max-height", timeTableHeight)
                .addClass("is_scrollable")
                .css("position", "relative")
                .css("opacity", "1");
        } else {
            timeTable.css("position", "relative").css("opacity", "1");
        }
    }
    // Namespaced + .off() first: these are bound to persistent window/document targets and
    // sln_stepDate() re-runs on every AJAX date-step load. Without de-duping, each visit added
    // another ajaxComplete handler that fired sln_timeScroll() on every site-wide AJAX.
    $(window).off("load.slnTimeScroll").on("load.slnTimeScroll", function () {
        setTimeout(function () {
            sln_timeScroll();
        }, 200);
    });
    $(window).off("resize.slnTimeScroll").on("resize.slnTimeScroll", function () {
        setTimeout(function () {
            sln_timeScroll();
        }, 200);
    });
    $(document).off("ajaxComplete.slnTimeScroll").on("ajaxComplete.slnTimeScroll", function (event, request, settings) {
        setTimeout(function () {
            sln_timeScroll();
        }, 200);
    });
    setTimeout(function () {
        sln_timeScroll();
    }, 200);
    //$("#sln_timepicker_viewdate").on("click", function() {
    //    sln_timeScroll();
    //});
    if ($(".cloned-data").length) {
        $("#save-post").attr("disabled", "disabled");
    }
    sln_initDatepickers($, items);
    sln_initTimepickers($, items);

    // Ensure timezone is always populated before the validate AJAX fires.
    if (
        !$('input[name="sln[customer_timezone]"]').val() &&
        $('input[name="sln[customer_timezone]"]').length
    ) {
        $('input[name="sln[customer_timezone]"]').val(
            new window.Intl.DateTimeFormat().resolvedOptions().timeZone
        );
    }

    // Always validate on date-step init, regardless of whether timezone was
    // already set from a previous booking session.
    //
    // Without this call, two issues compound:
    //   1. Stale HTML data-intervals can mark the auto-selected date as
    //      .disabled, so both the direct .day click handler and the
    //      datepicker library bail out on the first user click (both check
    //      hasClass("disabled") / target.is(".disabled") and return early).
    //   2. refreshAvailableDatesOnLoad() only updates the calendar date grid;
    //      it never calls sln_renderAvailableTimeslots, so time slots remain
    //      blank until the user manages to trigger a changeDay event.
    //
    // This call fetches fresh intervals (dates + times) for the auto-selected
    // date, renders the time-slot panel immediately, and re-enables the correct
    // calendar days — all before the user needs to click anything.
    if ($(".sln_datepicker div").length) {
        // PERFORMANCE: skip the redundant init-time validate() when the date step
        // was just rendered via AJAX (wizard navigation). In that case the server
        // already embedded freshly computed intervals in data-intervals, so the
        // calendar days and time slots are correct and a second full availability
        // computation (checkDate) would only duplicate work — the single biggest
        // contributor to the slow attendant→date transition.
        //
        // Two safety conditions keep behavior identical where the init validate()
        // is actually needed:
        //   - Full page loads (flag not set): data-intervals may come from a cached
        //     HTML page and must be refreshed.
        //   - Customer-timezone display: slots must be recomputed client-side, which
        //     only the init validate() (checkDate carrying the browser timezone) does.
        var freshAjaxRender = window.__slnStepFromAjax === true;
        window.__slnStepFromAjax = false;
        var needsTimezoneRecompute =
            typeof salon !== "undefined" &&
            salon.display_slots_customer_timezone === "1";
        // Only skip when the server render already produced bookable time slots for
        // the auto-selected date. When it did not (day full / needs auto-retry to
        // the next available date), fall through to validate() so that logic runs.
        //
        // A length check on items.intervals.times is NOT sufficient: intervals.times
        // can carry values that do not correspond to any .minute[data-ymd] cell in the
        // rendered time grid (that grid is generated from the salon's workTimes /
        // minuteStep by sln_initTimepickers() above). When that happens the panel shows
        // no selectable slot even though times.length > 0, and skipping the init
        // validate() leaves the grid empty until the user manually changes the day.
        // Require at least one available time to intersect the rendered grid before
        // treating the server render as authoritative.
        var slnAvailableTimes =
            items.intervals && items.intervals.times
                ? Object.values(items.intervals.times)
                : [];
        var hasRenderedTimes = false;
        for (var slnTimeIdx = 0; slnTimeIdx < slnAvailableTimes.length; slnTimeIdx++) {
            if ($('.minute[data-ymd="' + slnAvailableTimes[slnTimeIdx] + '"]').length) {
                hasRenderedTimes = true;
                break;
            }
        }
        if (freshAjaxRender && !needsTimezoneRecompute && hasRenderedTimes) {
            // Server-rendered intervals are authoritative for the first view; mark
            // valid so the submit handler advances without a pre-submit re-check.
            isValid = true;
        } else {
            validate($(".sln_datepicker div"), false, true);
        }
    }
}

function sln_serviceTotal($) {
    var $checkboxes = $('.sln-service-list input[type="checkbox"]');
    var $totalbox = $("#services-total");
    function evalTot() {
        var tot = 0;
        var checkedCount = 0;
        $checkboxes.each(function () {
            var count =
                $(this)
                    .closest(".sln-service")
                    .find(".sln-service-count-input")
                    .val() || 1;
            if ($(this).is(":checked")) {
                tot += $(this).data("price") * count;
                checkedCount++;
            }
        });
        var decimals = parseFloat(tot) === parseFloat(parseInt(tot)) ? 0 : 2;
        $totalbox.text(
            $totalbox.data("symbol-left") +
            ($totalbox.data("symbol-left") !== "" ? " " : "") +
            tot.formatMoney(
                decimals,
                $totalbox.data("symbol-decimal"),
                $totalbox.data("symbol-thousand")
            ) +
            ($totalbox.data("symbol-right") !== "" ? " " : "") +
            $totalbox.data("symbol-right")
        );
        if ($("#salon-step-services").length) {
            if (checkedCount > 0) {
                $("#sln-step-submit").parent().removeClass("sln-btn--disabled");
            } else {
                $("#sln-step-submit").parent().addClass("sln-btn--disabled");
            }
        }
    }

    function checkServices($) {
        var form, data;
        if ($("#salon-step-services").length) {
            form = $("#salon-step-services");
            data =
                form.serialize() +
                "&action=salon&method=CheckServices&part=primaryServices&security=" +
                salon.ajax_nonce;
        } else if ($("#salon-step-secondary").length) {
            form = $("#salon-step-secondary");
            data =
                form.serialize() +
                "&action=salon&method=CheckServices&part=secondaryServices&security=" +
                salon.ajax_nonce;
        } else {
            return;
        }

        $.ajax({
            url: salon.ajax_url,
            data: data,
            method: "POST",
            dataType: "json",
            success: function (data) {
                if (!data.success) {
                    var alertBox = $(
                        '<div class="sln-alert sln-alert--problem sln-service-error"></div>'
                    );
                    $.each(data.errors, function () {
                        alertBox.append("<p>").html(this);
                    });
                } else {
                    $(".sln-alert.sln-service-error").remove();
                    if (data.services)
                        $.each(data.services, function (index, value) {
                            var checkbox = $("#sln_services_" + index);
                            var errorsArea = $("#sln_services_" + index)
                                .closest(".sln-service")
                                .find(".errors-area");
                            if (value.status == -1) {
                                var alertBox = $(
                                    '<div class="sln-alert sln-alert-medium sln-alert--problem sln-service-error visible"><p>' +
                                    value.error +
                                    "</p></div>"
                                );
                                checkbox
                                    .attr("checked", false)
                                    .attr("disabled", "disabled")
                                    .trigger("change");
                                errorsArea.html(alertBox);
                            } else if (value.status == 0) {
                                checkbox
                                    .attr("checked", false)
                                    .attr("disabled", false)
                                    .trigger("change");
                            } else if (value.status == 1) {
                                checkbox
                                    .attr("checked", true)
                                    .trigger("change");
                            }
                        });
                    evalTot();
                }
            },
        });
    }

    $checkboxes.on("click", function () {
        checkServices($);
    });
    checkServices($);
    evalTot();
}

var chooseAsistentForMe;
function sln_stepAttendant($) {
    if (chooseAsistentForMe != undefined) {
        return;
    }
    chooseAsistentForMe = $("#sln_attendant_0").length;
    if (
        1 + chooseAsistentForMe ==
        $('input[name="sln[attendant]"]').length -
        $(".sln-alert.sln-alert--problem.sln-service-error").length
    ) {
        $('#sln-salon-booking input[name="sln[attendant]"]').each(function () {
            if (0 != $(this).val()) {
                $(this).trigger("click");
                var form = $(this).closest("form");
                $(
                    "#sln-salon input.sln-invalid,#sln-salon textarea.sln-invalid,#sln-salon select.sln-invalid"
                ).removeClass("sln-invalid");
                if (form[0].checkValidity()) {
                    sln_loadStep(
                        $,
                        form.serialize() +
                        "&" +
                        $("#sln-step-submit").data("salon-data")
                    );
                } else {
                    $(
                        "#sln-salon input:invalid,#sln-salon textarea:invalid,#sln-salon select:invalid"
                    )
                        .addClass("sln-invalid")
                        .attr("placeholder", salon.checkout_field_placeholder);
                    $(
                        "#sln-salon input:invalid,#sln-salon textarea:invalid,#sln-salon select:invalid"
                    )
                        .parent()
                        .addClass("sln-invalid-p")
                        .attr("data-invtext", salon.checkout_field_placeholder);
                }
                return false;
            }
        });
    }
}

function sln_attendantTotal($) {
    var $checkboxes = $(
        'input[name*="sln[attendants]"], input[name*="sln[attendant]"]'
    );
    var $totalbox = $("#services-total");
    function evalTot() {
        var tot = 0;
        $checkboxes.each(function () {
            if ($(this).is(":checked")) {
                $(this)
                    .closest(".sln-attendant")
                    .find(".sln-list__item__price")
                    .each(function () {
                        tot += $(this).data("price");
                    });
            }
        });
        var decimals = parseFloat(tot) === parseFloat(parseInt(tot)) ? 0 : 2;
        $totalbox.text(
            $totalbox.data("symbol-left") +
            ($totalbox.data("symbol-left") !== "" ? " " : "") +
            tot.formatMoney(
                decimals,
                $totalbox.data("symbol-decimal"),
                $totalbox.data("symbol-thousand")
            ) +
            ($totalbox.data("symbol-right") !== "" ? " " : "") +
            $totalbox.data("symbol-right")
        );
    }

    $checkboxes.on("change", function () {
        evalTot();
    });
    evalTot();
}

function sln_initDatepickers($, data) {
    $(".sln_datepicker div").each(function () {
        $(this).attr("readonly", "readonly");
        if ($(this).hasClass("started")) {
            return;
        } else {
            $(this)
                .addClass("started")
                .datetimepicker({
                    format: $(this).data("format"),
                    weekStart: $(this).data("weekstart"),
                    minuteStep: 60,
                    minView: 2,
                    maxView: 4,
                    language: $(this).data("locale"),
                })
                .on("changeMonth", function () {
                    $("body").trigger("sln_date");
                })
                .on("changeYear", function () {
                    $("body").trigger("sln_date");
                })
                .on("hide", function () {
                    if ($(this).is(":focus"));
                    $(this).trigger("blur");
                });
            $("body").trigger("sln_date");

            var datetimepicker = $(this).data("datetimepicker");

            var suggestedDate = $.fn.datetimepicker.DPGlobal.parseDate(
                data.intervals.suggestedDate,
                datetimepicker.format,
                datetimepicker.language,
                datetimepicker.formatType
            );

            // Set sln[date] before setUTCDate.  setUTCDate() calls fill()
            // which re-renders the calendar HTML; having the correct date
            // value in the input at this point ensures that the validate()
            // call made immediately after sln_initDatepickers returns sends
            // the correct date to the server.
            $("input[name='sln[date]']").val(data.intervals.suggestedDate);

            datetimepicker.setUTCDate(suggestedDate);

            var dateString = suggestedDate.toLocaleDateString(
                datetimepicker.language.replace("_", "-"),
                {
                    weekday: "long",
                    year: "numeric",
                    month: "long",
                    day: "numeric",
                    timeZone: "UTC",
                }
            );
            $("#sln_timepicker_viewdate").text(
                dateString + " | " + data.intervals.suggestedTime
            );
        }
    });
    var elementExists = document.getElementById("sln-salon");
    if (elementExists) {
        setTimeout(function () {
            $(".datetimepicker.sln-datetimepicker").wrap(
                "<div class='sln-salon-bs-wrap'></div>"
            );
        }, 50);
    }

    if (document.dir === "rtl") {
        swapNodes(
            $(".datetimepicker-days .table-condensed .prev"),
            $(".datetimepicker-days .table-condensed .next")
        );
    }

    function swapNodes(a, b) {
        var aNext = $("<div>").insertAfter(a);
        a.insertAfter(b);
        b.insertBefore(aNext);
        // remove marker div
        aNext.remove();
    }
}

function sln_initTimepickers($, data) {
    $(".sln_timepicker div").each(function () {
        $(this).attr("readonly", "readonly");
        if ($(this).hasClass("started")) {
            return;
        } else {
            var picker = $(this)
                .addClass("started")
                .datetimepicker({
                    format: $(this).data("format"),
                    minuteStep: $(this).data("interval"),
                    minView: 0,
                    maxView: 0,
                    startView: 0,
                    showMeridian: $(this).data("meridian") ? true : false,
                })
                .on("show", function () {
                    $("body").trigger("sln_date");
                })
                .on("place", function () {
                    sln_renderAvailableTimeslots($, data);

                    $("body").trigger("sln_date");
                })
                .on("changeMinute", function () {
                    sln_updateDatepickerTimepickerSlots(
                        $,
                        data.intervals,
                        data.bookint_id
                    );

                    // $("body").trigger("sln_date");
                })
                .on("hide", function () {
                    if ($(this).is(":focus"));
                    $(this).blur();
                })

                .data("datetimepicker").picker;
            picker.addClass("timepicker");

            picker
                .find(".datetimepicker-minutes")
                .prepend(
                    $(
                        '<div class="sln-datetimepicker-minutes-wrapper-table"></div>'
                    ).append(picker.find(".datetimepicker-minutes table"))
                );

            function convertTo24HrsFormat(time) {
                const slicedTime = time.split(/(pm|am)/gm)[0];

                let [hours, minutes] = slicedTime.split(":");

                if (hours === "12") {
                    hours = "00";
                }

                if (time.endsWith("pm")) {
                    hours = parseInt(hours, 10) + 12;
                }

                return `${String(hours).padStart(2, 0)}:${String(
                    minutes
                ).padStart(2, 0)}`;
            }

            var suggestedTime = convertTo24HrsFormat(
                data.intervals.suggestedTime
            );
            var hours = parseInt(suggestedTime, 10) || 0;
            var datetimepicker = $(this).data("datetimepicker");
            datetimepicker.fillTime = function (
                dates,
                years,
                month,
                dayMonth,
                hours,
                minutes
            ) {
                sln_updateDatepickerTimepickerSlots(
                    $,
                    data.intervals,
                    data.bookingId
                );
            };
            datetimepicker.viewDate.setUTCHours(hours);
            var minutes =
                parseInt(
                    suggestedTime.substr(suggestedTime.indexOf(":") + 1),
                    10
                ) || 0;
            datetimepicker.viewDate.setUTCMinutes(minutes);

            sln_renderAvailableTimeslots($, data);

            $("body").trigger("sln_date");

            picker.find("tr td").addClass("disabled");
        }
    });
}
/* ========================================================================
 * Bootstrap: transition.js v3.2.0
 * http://getbootstrap.com/javascript/#transitions
 * ========================================================================
 * Copyright 2011-2014 Twitter, Inc.
 * Licensed under MIT (https://github.com/twbs/bootstrap/blob/master/LICENSE)
 * ======================================================================== */

+(function ($) {
    "use strict";

    // CSS TRANSITION SUPPORT (Shoutout: http://www.modernizr.com/)
    // ============================================================

    function transitionEnd() {
        var el = document.createElement("bootstrap");

        var transEndEventNames = {
            WebkitTransition: "webkitTransitionEnd",
            MozTransition: "transitionend",
            OTransition: "oTransitionEnd otransitionend",
            transition: "transitionend",
        };

        for (var name in transEndEventNames) {
            if (el.style[name] !== undefined) {
                return { end: transEndEventNames[name] };
            }
        }

        return false; // explicit for ie8 (  ._.)
    }

    // http://blog.alexmaccaw.com/css-transitions
    $.fn.emulateTransitionEnd = function (duration) {
        var called = false;
        var $el = this;
        $(this).one("bsTransitionEnd", function () {
            called = true;
        });
        var callback = function () {
            if (!called) $($el).trigger($.support.transition.end);
        };
        setTimeout(callback, duration);
        return this;
    };

    $(function () {
        $.support.transition = transitionEnd();

        if (!$.support.transition) return;

        $.event.special.bsTransitionEnd = {
            bindType: $.support.transition.end,
            delegateType: $.support.transition.end,
            handle: function (e) {
                if ($(e.target).is(this))
                    return e.handleObj.handler.apply(this, arguments);
            },
        };
    });
})(jQuery);

/* ========================================================================
 * Bootstrap: collapse.js v3.2.0
 * http://getbootstrap.com/javascript/#collapse
 * ========================================================================
 * Copyright 2011-2014 Twitter, Inc.
 * Licensed under MIT (https://github.com/twbs/bootstrap/blob/master/LICENSE)
 * ======================================================================== */

+(function ($) {
    "use strict";

    // COLLAPSE PUBLIC CLASS DEFINITION
    // ================================

    var Collapse = function (element, options) {
        this.$element = $(element);
        this.options = $.extend({}, Collapse.DEFAULTS, options);
        this.transitioning = null;

        if (this.options.parent) this.$parent = $(this.options.parent);
        if (this.options.toggle) this.toggle();
    };

    Collapse.VERSION = "3.2.0";

    Collapse.DEFAULTS = {
        toggle: true,
    };

    Collapse.prototype.dimension = function () {
        var hasWidth = this.$element.hasClass("width");
        return hasWidth ? "width" : "height";
    };

    Collapse.prototype.show = function () {
        if (this.transitioning || this.$element.hasClass("in")) return;

        var startEvent = $.Event("show.bs.collapse");
        this.$element.trigger(startEvent);
        if (startEvent.isDefaultPrevented()) return;

        var actives = this.$parent && this.$parent.find("> .panel > .in");

        if (actives && actives.length) {
            var hasData = actives.data("bs.collapse");
            if (hasData && hasData.transitioning) return;
            Plugin.call(actives, "hide");
            hasData || actives.data("bs.collapse", null);
        }

        var dimension = this.dimension();

        this.$element
            .removeClass("collapse")
            .addClass("collapsing")
        [dimension](0);

        this.transitioning = 1;

        var complete = function () {
            this.$element
                .removeClass("collapsing")
                .addClass("collapse in")
            [dimension]("");
            this.transitioning = 0;
            this.$element.trigger("shown.bs.collapse");
        };

        if (!$.support.transition) return complete.call(this);

        var scrollSize = $.camelCase(["scroll", dimension].join("-"));

        this.$element
            .one("bsTransitionEnd", $.proxy(complete, this))
            .emulateTransitionEnd(350)
        [dimension](this.$element[0][scrollSize]);
    };

    Collapse.prototype.hide = function () {
        if (this.transitioning || !this.$element.hasClass("in")) return;

        var startEvent = $.Event("hide.bs.collapse");
        this.$element.trigger(startEvent);
        if (startEvent.isDefaultPrevented()) return;

        var dimension = this.dimension();

        this.$element[dimension](this.$element[dimension]())[0].offsetHeight;

        this.$element
            .addClass("collapsing")
            .removeClass("collapse")
            .removeClass("in");

        this.transitioning = 1;

        var complete = function () {
            this.transitioning = 0;
            this.$element
                .trigger("hidden.bs.collapse")
                .removeClass("collapsing")
                .addClass("collapse");
        };

        if (!$.support.transition) return complete.call(this);

        this.$element[dimension](0)
            .one("bsTransitionEnd", $.proxy(complete, this))
            .emulateTransitionEnd(350);
    };

    Collapse.prototype.toggle = function () {
        this[this.$element.hasClass("in") ? "hide" : "show"]();
    };

    // COLLAPSE PLUGIN DEFINITION
    // ==========================

    function Plugin(option) {
        return this.each(function () {
            var $this = $(this);
            var data = $this.data("bs.collapse");
            var options = $.extend(
                {},
                Collapse.DEFAULTS,
                $this.data(),
                typeof option == "object" && option
            );

            if (!data && options.toggle && option == "show") option = !option;
            if (!data)
                $this.data("bs.collapse", (data = new Collapse(this, options)));
            if (typeof option == "string") data[option]();
        });
    }

    var old = $.fn.collapse;

    $.fn.collapse = Plugin;
    $.fn.collapse.Constructor = Collapse;

    // COLLAPSE NO CONFLICT
    // ====================

    $.fn.collapse.noConflict = function () {
        $.fn.collapse = old;
        return this;
    };

    // COLLAPSE DATA-API
    // =================

    $(document).on(
        "click.bs.collapse.data-api",
        '[data-toggle="collapse"]',
        function (e) {
            var href;
            var $this = $(this);
            var target =
                $this.attr("data-target") ||
                e.preventDefault() ||
                ((href = $this.attr("href")) &&
                    href.replace(/.*(?=#[^\s]+$)/, "")); // strip for ie7
            var $target = $(target);
            var data = $target.data("bs.collapse");
            var option = data ? "toggle" : $this.data();
            var parent = $this.attr("data-parent");
            var $parent = parent && $(parent);

            if (!data || !data.transitioning) {
                if ($parent)
                    $parent
                        .find(
                            '[data-toggle="collapse"][data-parent="' +
                            parent +
                            '"]'
                        )
                        .not($this)
                        .addClass("collapsed");
                $this[$target.hasClass("in") ? "addClass" : "removeClass"](
                    "collapsed"
                );
            }

            Plugin.call($target, option);
        }
    );
})(jQuery);

+(function ($) {
    var tabLinks =
        ".sln-content__tabs__nav__item a, .sln-account__nav__item a, .sln-summary__tabs__nav__item a";

    // Themes can load another Bootstrap version next to ours. Both keep their tab
    // object in the same "bs.tab" data, so a click can be handled by the other one.
    // Bootstrap 4 marks the link as active (we use the li) and, without ".nav-item",
    // never clears it on the previous link: once each tab had been opened, it took
    // them all as already open and ignored every click. Set the final state
    // ourselves, only in this tab group. With our Bootstrap alone nothing changes.
    function syncTab(link) {
        var $link = $(link);
        var $item = $link.closest("li");
        var $pane = $($link.attr("data-target") || $link.attr("href"));

        if (!$pane.length) {
            return;
        }

        $item.siblings().removeClass("active current").children("a").removeClass("active");
        $item.addClass("active");
        if ($item.hasClass("sln-content__tabs__nav__item")) {
            $item.addClass("current");
        }
        $pane.siblings(".tab-pane").removeClass("active");
        $pane.addClass("active");
    }

    // Use event delegation so tab clicks work for both static (container.php)
    // and dynamically AJAX-loaded tabs (e.g. the booking details step).
    $(document).on("click", tabLinks, function (e) {
        e.preventDefault();
        if ($.fn.tab) {
            $(this).tab("show");
        }
        syncTab(this);
    });
    // Tabs opened from code, e.g. by the My Account URL hash.
    $(document).on("shown.bs.tab", tabLinks, function () {
        syncTab(this);
    });
})(jQuery);

function sln_facebookInit() {
    window.fbAsyncInit = function () {
        FB.init({
            appId: salon.fb_app_id,
            cookie: true,
            xfbml: true,
            version: "v2.8",
        });
        FB.AppEvents.logPageView();

        jQuery("[data-salon-click=fb_login]")
            .off("click")
            .on("click", function () {
                FB.login(
                    function () {
                        sln_facebookLogin();
                    },
                    { scope: "email" }
                );

                return false;
            });
    };

    (function (d, s, id) {
        var js,
            fjs = d.getElementsByTagName(s)[0];
        if (d.getElementById(id)) {
            return;
        }
        js = d.createElement(s);
        js.id = id;

        var locale =
            typeof salon.fb_locale !== "undefined" ? salon.fb_locale : "en_US";

        js.src = "//connect.facebook.net/" + locale + "/sdk.js";
        fjs.parentNode.insertBefore(js, fjs);
    })(document, "script", "facebook-jssdk");
}

function sln_facebookLogin() {
    var auth = FB.getAuthResponse();

    if (!auth) {
        return;
    }

    var $form = jQuery("#salon-step-details");

    if ($form.length) {
        $form.append(
            '<input type="hidden" name="fb_access_token" value="' +
            auth.accessToken +
            '" />'
        );
        $form.find("[name=submit_details]").trigger("click");
        return;
    }

    jQuery.ajax({
        url: salon.ajax_url,
        data: {
            accessToken: auth.accessToken,
            action: "salon",
            method: "FacebookLogin",
            security: salon.ajax_nonce,
        },
        method: "POST",
        dataType: "json",
        success: function (response) {
            if (response.success) {
                location.reload();
            } else {
                alert("error");
                //console.log(response);
            }
        },
        error: function (data) {
            alert("error");
            //console.log(data);
        },
    });
}

function sln_salonBookingCalendarInit() {
    if (jQuery("#sln-salon-booking-calendar-shortcode").length === 0) {
        return;
    }
    sln_salonBookingCalendarInitTooltip();

    setInterval(function () {
        jQuery.ajax({
            url: salon.ajax_url,
            data: {
                action: "salon",
                method: "salonCalendar",
                security: salon.ajax_nonce,
                attrs: JSON.parse(
                    jQuery(
                        "#sln-salon-booking-calendar-shortcode .booking-main"
                    ).attr("data-attrs")
                ),
            },

            method: "POST",
            dataType: "json",
            converters: {
                "text json": function (data) {
                    data = data.replaceAll("\\ /", "\\/");
                    return JSON.parse(data);
                },
            },
            success: function (data) {
                if (data.success) {
                    var $wrapper = jQuery("#sln-salon-booking-calendar-shortcode > .wrapper");
                    var $parsed  = jQuery('<div>').html(data.content);

                    // Collect column IDs from both current DOM and new response
                    var curIds = $wrapper.find('.sbc-col').map(function () { return this.id; }).get().sort().join(',');
                    var newIds = $parsed.find('.sbc-col').map(function () { return this.id; }).get().sort().join(',');

                    if (curIds === newIds && curIds !== '') {
                        // Smart update: only replace day content per column.
                        // Avatar <img> elements are never touched → zero flicker.
                        $parsed.find('.sbc-col').each(function () {
                            var $newCol  = jQuery(this);
                            var $curDays = jQuery('#' + this.id).find('.sbc-days');
                            var newHtml  = $newCol.find('.sbc-days').html();
                            if ($curDays.html() !== newHtml) {
                                $curDays.html(newHtml);
                            }
                        });
                    } else {
                        // Assistant structure changed: fall back to full replacement
                        $wrapper.html(data.content);
                    }

                    sln_salonBookingCalendarShowUpdated();
                    sln_salonBookingCalendarInitTooltip();
                } else if (data.redirect) {
                    window.location.href = data.redirect;
                } else if (data.errors) {
                    // TODO: display errors
                }
            },
            error: function () {
                // silently ignore transient network errors
            },
        });
    }, 10 * 1000);
}

function sln_salonBookingCalendarShowUpdated() {
    var $badge = jQuery('#sln-salon-booking-calendar-shortcode .sbc-sync-badge');
    if (!$badge.length) { return; }

    var now = new Date();
    var hh  = String(now.getHours()).padStart(2, '0');
    var mm  = String(now.getMinutes()).padStart(2, '0');
    $badge.text('\u21BB ' + hh + ':' + mm);

    // Restart the flash animation even if already running
    $badge.removeClass('is-updated is-visible');
    $badge[0].offsetWidth; // force reflow
    $badge.addClass('is-visible is-updated');
}

function sln_salonBookingCalendarInitTooltip() {
    jQuery('[data-toggle="tooltip"]').tooltip();
}

function sln_createRatings(readOnly, view) {
    jQuery("[name=sln-rating]").each(function () {
        if (jQuery(this).val()) {
            sln_createRaty(jQuery(this), readOnly, view);
        }
    });
}

function sln_createRaty($rating, readOnly, view) {
    readOnly = readOnly == undefined ? false : readOnly;
    view = view == undefined ? "star" : view;

    var starOnClass = "glyphicon";
    var starOffClass = "glyphicon";

    if (view === "circle") {
        starOnClass += " sln-rate-service-on";
        starOffClass += " sln-rate-service-off";
    } else {
        starOnClass += " glyphicon-star";
        starOffClass += " glyphicon-star-empty";
    }

    var $ratyElem = $rating.parent().find(".rating");
    $ratyElem.raty({
        score: jQuery($rating).val(),
        space: false,
        path: salon.images_folder,
        readOnly: readOnly,
        starType: "i",
        starOff: starOffClass,
        starOn: starOnClass,
    });
    $ratyElem.css("display", "block");
}

function convertTo24Hour(time) {
    const regex12Hour = /^(1[0-2]|0?[1-9]):([0-5][0-9])(am|pm)$/i;

    if (regex12Hour.test(time)) {
        let [_, hours, minutes, period] = time.match(regex12Hour);

        hours = parseInt(hours, 10);
        if (period.toLowerCase() === "pm" && hours !== 12) {
            hours += 12;
        }

        if (period.toLowerCase() === "am" && hours === 12) {
            hours = 0;
        }

        return `${hours.toString().padStart(2, "0")}:${minutes}`;
    }

    const regex24Hour = /^([01]\d|2[0-3]):([0-5]\d)$/;

    if (regex24Hour.test(time)) {
        return time;
    }
}

function sln_renderAvailableTimeslots($, data, changeMinute = false) {
    let bookingId = data.booking_id;
    let elementId = `#sln-booking-id-resch-${bookingId}`;
    let element = $(elementId);
    let tableCells;

    if (!element.length) {
        if ($("#sln_timepicker_viewdate").length) {
            tableCells = $(".datetimepicker-minutes table tr td");
        } else {
            return;
        }
    } else {
        tableCells = element.find(".datetimepicker-minutes table tr td");
    }

    if (!changeMinute) {
        tableCells.html("");
    } else {
        var tmpdatetimepicker = tableCells.html();
        var validatingMessage =
            '<div class="sln-loader">' + salon.txt_validating + "</div>";
        tableCells
            .addClass("sln-notifications--active")
            .html(validatingMessage);
    }

    //for active timeslot to stay
    if (!element.length) {
        var datetimepicker = $(".sln_timepicker div").data("datetimepicker");
    } else {
        var datetimepicker = element
            .find(".sln_timepicker div")
            .data("datetimepicker");
    }

    var DtHours = datetimepicker.viewDate.getUTCHours();
    DtHours = DtHours >= 10 ? DtHours : "0" + DtHours;
    var DtMinutes = datetimepicker.viewDate.getUTCMinutes();
    DtMinutes = DtMinutes >= 10 ? DtMinutes : "0" + DtMinutes;
    var DtTime = DtHours + ":" + DtMinutes;

    var date = datetimepicker.getDate();
    var hours = parseInt(DtTime, 10) || 0;
    var minutes = parseInt(DtTime.substr(DtTime.indexOf(":") + 1), 10) || 0;

    date.setUTCHours(hours);
    date.setUTCMinutes(minutes);
    let dateString =
        $("#sln_timepicker_viewdate").text().split("|")[0] +
        " | " +
        $.fn.datetimepicker.DPGlobal.formatDate(
            date,
            datetimepicker.format,
            datetimepicker.language,
            datetimepicker.formatType
        );
    $("#sln_timepicker_viewdate").text(dateString);

    var html = [];

    if (changeMinute) {
        tableCells.removeClass("sln-notifications--active").html("");
        tableCells.html(tmpdatetimepicker);

        tableCells.find("span").each(function () {
            var $span = $(this);
            var timeSlot = convertTo24Hour($span.text().trim());

            if (data.intervals.workTimes[timeSlot]) {
                hours = parseInt(timeSlot, 10) || 0;
                minutes =
                    parseInt(timeSlot.substr(timeSlot.indexOf(":") + 1), 10) ||
                    0;

                date.setUTCHours(hours);
                date.setUTCMinutes(minutes);

                var timeHTML =
                    '<span data-ymd="' +
                    timeSlot +
                    '" class="minute' +
                    (timeSlot === DtTime ? " active" : "") +
                    ($span.text().endsWith("pm") ? " hour_pm" : "") + // see botstrap-datetimepicker target.is('.minute')
                    '">' +
                    $.fn.datetimepicker.DPGlobal.formatDate(
                        date,
                        datetimepicker.format,
                        datetimepicker.language,
                        datetimepicker.formatType
                    ) +
                    "</span>";

                $span.replaceWith(timeHTML);
            }
        });
    } else {
        // Build the time-cell grid from the UNION of workTimes (the salon's
        // general working-hours grid) and times (the actually-bookable slots).
        // A bookable slot can legitimately fall OUTSIDE the general grid — e.g. a
        // late Thursday 20:30 slot when the standard grid ends at ~19:00. Rendering
        // only workTimes leaves such a slot with no cell, so
        // sln_updateDatepickerTimepickerSlots() has nothing to enable: every cell
        // stays disabled (and is hidden by CSS), making the time list look empty
        // even though a valid slot exists. Including times guarantees each bookable
        // slot always has a cell to enable.
        var slotKeys = {};
        $.each(data.intervals.workTimes, function (value) {
            slotKeys[value] = true;
        });
        if (data.intervals.times) {
            $.each(data.intervals.times, function (key, value) {
                if (value) {
                    slotKeys[value] = true;
                }
            });
        }
        // Zero-padded 24h "HH:MM" strings sort correctly lexicographically, so any
        // injected slot lands in chronological order within the grid.
        var sortedKeys = Object.keys(slotKeys).sort();

        $.each(sortedKeys, function (i, value) {
            hours = parseInt(value, 10) || 0;
            minutes = parseInt(value.substr(value.indexOf(":") + 1), 10) || 0;

            date.setUTCHours(hours);
            date.setUTCMinutes(minutes);

            html.push(
                '<span data-ymd="' +
                value +
                '" class="minute disabled' +
                (value === DtTime ? " active" : "") +
                (hours > 12 ? " hour_pm" : "") +
                '">' +
                $.fn.datetimepicker.DPGlobal.formatDate(
                    date,
                    datetimepicker.format,
                    datetimepicker.language,
                    datetimepicker.formatType
                ) +
                "</span>"
            );
        });

        tableCells.html(html.join(""));
    }

    $(".datetimepicker-minutes table tr td .minute").on("click", function () {
        let bookingId = data.booking_id;
        let elementId = `#sln-booking-id-resch-${bookingId}`;
        let element = $(elementId);

        if (!element.length) {
            var datetimepicker = $(".sln_timepicker div").data(
                "datetimepicker"
            );
        } else {
            var datetimepicker = element
                .find(".sln_timepicker div")
                .data("datetimepicker");
        }

        var time = $(this).attr("data-ymd");

        var hours = parseInt(time, 10) || 0;
        var minutes = parseInt(time.substr(time.indexOf(":") + 1), 10) || 0;

        // Namespaced + .off() first: this runs on every minute-cell click, so a plain .on()
        // would accumulate one changeDate handler per click on the persistent picker element.
        datetimepicker.element.off("changeDate.slnMinute").on("changeDate.slnMinute", function () {
            datetimepicker.viewDate.setUTCHours(hours);
            datetimepicker.viewDate.setUTCMinutes(minutes);
        });
        let dateString =
            $("#sln_timepicker_viewdate").text().split("|")[0] + " | " + time;
        $("#sln_timepicker_viewdate").text(dateString);

        $("#sln-booking-cloned-notice").hide();
        $("input[name='sln[time]']").val(time);
        //for reschedule timepicker
        $("input[name='_sln_booking_time']").val(time);
    });

    setTimeout(() => {
        // Namespaced + .off() first: sln_renderAvailableTimeslots() runs on every validate(),
        // so a plain .on() would stack duplicate calendar-navigation handlers.
        $(".datetimepicker-days table tr th.next").off("click.slnCalNav").on("click.slnCalNav", function () {
            $("body").trigger("sln_date");
        });
        $(".datetimepicker-days table tr th.prev").off("click.slnCalNav").on("click.slnCalNav", function () {
            $("body").trigger("sln_date");
        });
    }, 0);
}
jQuery(function ($) {
    $(function () {
        if ($(".sln-customcolors").length) {
            $("body").addClass("sln-salon-page-customcolors");
        }
    });
});
// DIVI THEME ACCORDION FIX SNIPPET
jQuery(function ($) {
    if ($("body.theme-Divi").length || $("body.et_divi_theme").length) {
        $(".sln-panel-heading").off("click");
    }
});
// DIVI THEME ACCORDION FIX SNIPPET // END

function sln_applyTipsAmount() {
    var $ = jQuery;
    var amount = $("#sln_tips").val();

    if (!amount || amount.trim() === '') {
        $("#sln_tips_status").html("").append(
            $('<div class="sln-alert sln-alert--paddingleft sln-alert--problem"></div>')
                .append($("<p>").html("Please enter a tip amount"))
        );
        return false;
    }

    var data = {
        'sln[tips]': amount,
        'action': 'salon',
        'method': 'applyTipsAmount',
        'security': salon.ajax_nonce
    };

    if (salon.client_id) {
        data.sln_client_id = salon.client_id;
    }

    // Always pass the booking ID from the form — prevents ApplyTipsAmount from
    // picking up a stale booking via the session/transient when they are out of sync.
    var bookingId = $('input[name="sln_booking_id"]').val();
    if (bookingId) {
        data.sln_booking_id = bookingId;
    }

    $.ajax({
        url: salon.ajax_url,
        data: data,
        method: "POST",
        dataType: "json",
        success: function (data) {
            console.log('[Tips] AJAX response:', data);
            $("#sln_tips_status").find(".sln-alert").remove();
            var alertBox;
            if (data.success) {
                $("#sln_tips_value").html(data.tips);
                $(".sln-summary-row.sln-summary-row--tips").toggleClass(
                    "hide",
                    parseFloat(data.tips.replace(/[^0-9.,]/g, "")) === 0
                );
                
                $(".sln-total-price").html(data.total);
                // Refresh the amount inside the PAY button (deposit or full total).
                // Only the .sln-pay-amount span is updated, matching salon-discount.js.
                if (data.payButtonAmount != undefined) {
                    $(".sln-btn--nextstep .sln-pay-amount").html(data.payButtonAmount);
                }

                alertBox = $(
                    '<div class="sln-alert sln-alert--paddingleft sln-alert--success"></div>'
                );
            } else {
                console.log('[Tips] Error - no success flag in response');
                alertBox = $(
                    '<div class="sln-alert sln-alert--paddingleft sln-alert--problem"></div>'
                );
            }
            $(data.errors).each(function () {
                alertBox.append($("<p>").html(this));
            });
            $("#sln_tips_status").html("").append(alertBox);
        },
        error: function (xhr, status, error) {
            console.error('[Tips] AJAX error:', {xhr: xhr, status: status, error: error});
            $("#sln_tips_status").html("").append(
                $('<div class="sln-alert sln-alert--paddingleft sln-alert--problem"></div>')
                    .append($("<p>").html("Network error. Please try again."))
            );
        },
    });

    return false;
}

function sln_google_maps_places_api_callback() {
    if (
        typeof google == "object" &&
        typeof google.maps == "object" &&
        typeof google.maps.places == "object"
    ) {
        var address_inputs = [
            "_sln_booking_address",
            "sln_address",
            "salon_settings_gen_address",
            "sln_customer_meta__sln_address",
        ];
        address_inputs.forEach((address_input) => {
            var address_input_obj = document.getElementById(address_input);
            if (
                !!address_input_obj &&
                address_input_obj instanceof HTMLInputElement &&
                address_input_obj.type == "text"
            ) {
                new google.maps.places.Autocomplete(
                    document.getElementById(address_input)
                );
            }
        });
    }
}

jQuery(function ($) {
    function sln_rememberTab() {
        $.ajax({
            url: salon.ajax_url,
            method: "POST",
            dataType: "json",
            data: {
                action: "salon",
                method: "rememberTab",
                security: salon.ajax_nonce,
                tab: $(this).data("tab"),
            },
            error: function (error) {
                console.log("cannot remember tab");
            },
        });
    }

    $(".sln-content__tabs__nav__item a").on("click", sln_rememberTab);
});

// ============================================================================
// CRITICAL BOOKING FIELDS EXTRACTION
// Safari & Mobile Browser Compatibility Fix
// ============================================================================

/**
 * Extract critical booking fields that may be disabled during validation
 * 
 * PROBLEM: jQuery's serialize() excludes disabled form fields (jQuery standard behavior)
 * This causes data loss on Safari (desktop + mobile) and Chrome mobile when fields
 * are temporarily disabled during validation or when assistants are unavailable.
 * 
 * SOLUTION: Explicitly extract field values using .val() which works regardless
 * of disabled state. This ensures date/time/service/attendant data is always captured.
 * 
 * AFFECTED BROWSERS:
 * - Safari Desktop (Mac) - Stricter disabled field handling
 * - Safari iOS - Stricter handling + slower mobile JavaScript
 * - Chrome Mobile - Slower JavaScript creates timing windows
 * 
 * FIELDS EXTRACTED:
 * - sln[date] - Hidden input, disabled during validation (line 1836-1837)
 * - sln[time] - Hidden input, disabled during validation (line 1836-1837)
 * - sln[services][*] - Checkboxes, may be disabled if unavailable
 * - sln[attendant] - Radio button, disabled if unavailable (AttendantHelper.php:85)
 * - sln[attendants][*] - Multi-assistant mode radio buttons
 * - sln[service_count][*] - Variable quantity services
 * 
 * @param {jQuery} form - The form element
 * @returns {string} - Serialized critical field data (URL-encoded)
 */
function sln_extractCriticalBookingFields(form) {
    var criticalFields = [];
    
    // 1. DATE (hidden input - disabled during validation at line 1836)
    var dateField = form.find('input[name="sln[date]"]');
    if (dateField.length && dateField.val()) {
        criticalFields.push('sln[date]=' + encodeURIComponent(dateField.val()));
    }
    
    // 2. TIME (hidden input - disabled during validation at line 1837)
    var timeField = form.find('input[name="sln[time]"]');
    if (timeField.length && timeField.val()) {
        criticalFields.push('sln[time]=' + encodeURIComponent(timeField.val()));
    }
    
    // 3. SERVICES (checkboxes - may be disabled if unavailable)
    form.find('input[name^="sln[services]"]').each(function() {
        var $field = jQuery(this);
        // Use .val() instead of serialize() to bypass disabled state
        if ($field.is(':checked') && $field.val()) {
            criticalFields.push(encodeURIComponent($field.attr('name')) + '=' + encodeURIComponent($field.val()));
        }
    });
    
    // 4. ASSISTANT (radio button - disabled if unavailable per AttendantHelper.php line 85)
    var assistantField = form.find('input[name="sln[attendant]"]:checked');
    if (assistantField.length && assistantField.val()) {
        criticalFields.push('sln[attendant]=' + encodeURIComponent(assistantField.val()));
    }
    
    // 5. MULTI-ASSISTANTS (for multi-assistant bookings - may be disabled)
    form.find('input[name^="sln[attendants]"]').each(function() {
        var $field = jQuery(this);
        if ($field.is(':checked') && $field.val()) {
            criticalFields.push(encodeURIComponent($field.attr('name')) + '=' + encodeURIComponent($field.val()));
        }
    });
    
    // 6. SERVICE COUNT (for variable quantity services - may be hidden/disabled)
    form.find('input[name^="sln[service_count]"]').each(function() {
        var $field = jQuery(this);
        if ($field.val()) {
            criticalFields.push(encodeURIComponent($field.attr('name')) + '=' + encodeURIComponent($field.val()));
        }
    });
    
    return criticalFields.join('&');
}

// ============================================================================
// CLIENT_ID MANAGEMENT FUNCTIONS
// Safari/Mobile Compatibility - Multi-layered storage approach
// ============================================================================
// These functions handle client_id persistence across AJAX requests
// Critical for Safari with ITP (Intelligent Tracking Prevention) enabled
// ============================================================================

/**
 * Get the current client state from memory
 * Initializes window.SLN_BOOKING_CLIENT if it doesn't exist
 */
function sln_getClientState() {
    if (typeof window.SLN_BOOKING_CLIENT !== "object" || window.SLN_BOOKING_CLIENT === null) {
        window.SLN_BOOKING_CLIENT = { id: null, storage: "session" };
    }

    return window.SLN_BOOKING_CLIENT;
}

/**
 * Set the client state and persist it across multiple storage mechanisms
 * Uses progressive enhancement: localStorage -> cookie -> DOM
 * This ensures compatibility with Safari ITP and private browsing modes
 */
function sln_isValidClientId(id) {
    return typeof id === "string" && /^[a-f0-9]{32}$/i.test(id);
}

function sln_setClientState(id, storage) {
    var state = sln_getClientState();
    state.id = sln_isValidClientId(id) ? id.toLowerCase() : null;
    state.storage = storage || state.storage || "session";

    // MODERN BEST PRACTICE: Multi-layered storage with progressive enhancement
    // Layer 1: Try localStorage (fast, modern browsers)
    try {
        if (state.id) {
            window.localStorage.setItem("sln_client_id", state.id);
        } else {
            window.localStorage.removeItem("sln_client_id");
        }
    } catch (err) {
        // Safari ITP or private mode - silently continue to cookie fallback
    }

    // Layer 2: Cookie fallback (Safari-compatible, works when localStorage is blocked)
    // Benefits:
    // - Works in Safari with ITP enabled
    // - Works in private/incognito mode
    // - Persists across page reloads
    // - Server-side accessible if needed
    try {
        if (state.id) {
            // Set secure cookie with 2-hour expiration
            // SameSite=Strict: Only send cookie with same-site requests (CSRF protection)
            // Secure: Only send over HTTPS (required for SameSite=None, good practice anyway)
            var maxAge = 7200; // 2 hours in seconds
            var cookieValue = "sln_client_id=" + encodeURIComponent(state.id);
            var cookieAttrs = "; path=/; max-age=" + maxAge + "; SameSite=Strict";
            
            // Only add Secure flag if on HTTPS (development may use HTTP)
            if (window.location.protocol === "https:") {
                cookieAttrs += "; Secure";
            }
            
            document.cookie = cookieValue + cookieAttrs;
        } else {
            // Clear cookie by setting max-age=0
            document.cookie = "sln_client_id=; path=/; max-age=0";
        }
    } catch (err) {
        // Cookie blocked - rare, but handle gracefully
    }

    // Layer 3: DOM attribute (always works, session-only)
    var container = document.getElementById("sln-salon-booking");
    if (container) {
        container.setAttribute("data-client-id", state.id ? state.id : "");
    }
}

/**
 * Initialize client state from multiple storage sources
 * Checks DOM, memory, localStorage, and cookies in priority order
 * Called on page load and after each AJAX request
 */
function sln_initializeClientState($) {
    var container = $("#sln-salon-booking");
    if (!container.length) {
        return;
    }

    var storage = container.data("storage") || sln_getClientState().storage;
    var idFromDom = container.data("clientId");
    var idFromStorage = null;
    var idFromCookie = null;

    // MODERN BEST PRACTICE: Try multiple storage mechanisms in order of reliability
    // Layer 1: DOM data attribute (server-provided, most authoritative)
    // Already captured as idFromDom
    
    // Layer 2: Try localStorage (fast, modern browsers)
    try {
        idFromStorage = window.localStorage.getItem("sln_client_id");
    } catch (err) {
        // Safari ITP or private mode - continue to cookie fallback
        idFromStorage = null;
    }

    // Layer 3: Try cookie fallback (Safari-compatible)
    // This is critical for Safari with ITP enabled, which blocks/restricts localStorage
    try {
        var cookieMatch = document.cookie.match(/(?:^|;\s*)sln_client_id=([^;]+)/);
        if (cookieMatch && cookieMatch[1]) {
            idFromCookie = decodeURIComponent(cookieMatch[1]);
        }
    } catch (err) {
        // Cookie parsing error - rare, but handle gracefully
        idFromCookie = null;
    }

    // Layer 4: Current state in memory
    var currentState = sln_getClientState();
    
    // Resolve client_id with fallback chain (priority order)
    // 1. DOM (server-provided) - highest priority
    // 2. Current state (already in memory)
    // 3. localStorage (fast, but may be blocked)
    // 4. Cookie (Safari fallback)
    var candidates = [idFromDom, currentState.id, idFromStorage, idFromCookie];
    var resolvedId = null;
    for (var i = 0; i < candidates.length; i++) {
        if (sln_isValidClientId(candidates[i])) {
            resolvedId = candidates[i];
            break;
        }
    }

    sln_setClientState(resolvedId, storage);
    sln_syncClientIdFields($);
}

/**
 * Sync client_id to all form hidden fields
 * Ensures client_id is included in all form submissions
 */
function sln_syncClientIdFields($) {
    var clientId = sln_getClientState().id;
    if (!clientId) {
        return;
    }

    $("#sln-salon-booking form").each(function () {
        var $form = $(this);
        var $field = $form.find('input[name="sln_client_id"]');

        if ($field.length) {
            $field.val(clientId);
        } else {
            $("<input>", {
                type: "hidden",
                name: "sln_client_id",
                value: clientId,
            }).appendTo($form);
        }
    });
}

/**
 * Get client_id as URL parameter string
 * Returns empty string if no client_id is available
 */
function sln_getClientIdParam() {
    var clientId = sln_getClientState().id;
    if (!clientId) {
        return "";
    }
    return "sln_client_id=" + encodeURIComponent(clientId);
}

/**
 * Ensure client_id is included in AJAX request data
 * Handles both FormData objects and query strings
 */
function sln_ensureClientIdInData(data) {
    var clientParam = sln_getClientIdParam();
    if (!clientParam) {
        return data;
    }

    if (typeof FormData !== "undefined" && data instanceof FormData) {
        if (!data.has("sln_client_id")) {
            data.append("sln_client_id", sln_getClientState().id);
        }
        return data;
    }

    if (typeof data === "string") {
        if (data.indexOf("sln_client_id=") === -1) {
            data += (data.length ? "&" : "") + clientParam;
        }
        return data;
    }

    return data;
}

// ============================================================================
// DEBUG PANEL - Visible debug logs for troubleshooting
// ============================================================================

/**
 * Check if debug mode is enabled
 * Activated with ?sln_debug=1 in URL
 */
function sln_isDebugMode() {
    // Server-side gate: debug setting enabled AND current user can manage the salon.
    if (typeof salon === "undefined" || !salon || salon.debug_panel !== '1') {
        return false;
    }
    var urlParams = new URLSearchParams(window.location.search);
    return urlParams.get('sln_debug') === '1';
}

/**
 * Initialize debug panel if debug mode is enabled
 */
function sln_initDebugPanel($) {
    if (!sln_isDebugMode()) {
        return;
    }
    
    // Ensure jQuery is available
    $ = $ || jQuery;
    
    // Create debug panel if it doesn't exist
    if ($("#sln-debug-panel").length === 0) {
        var panelHtml = '<div id="sln-debug-panel" style="' +
            'position: fixed; ' +
            'bottom: 0; ' +
            'right: 0; ' +
            'width: 400px; ' +
            'max-height: 500px; ' +
            'background: #1a1a1a; ' +
            'color: #00ff00; ' +
            'font-family: monospace; ' +
            'font-size: 11px; ' +
            'overflow-y: auto; ' +
            'z-index: 999999; ' +
            'border: 2px solid #00ff00; ' +
            'box-shadow: 0 0 20px rgba(0, 255, 0, 0.3);' +
            '">' +
            '<div style="' +
                'position: sticky; ' +
                'top: 0; ' +
                'background: #000; ' +
                'padding: 8px; ' +
                'border-bottom: 1px solid #00ff00; ' +
                'display: flex; ' +
                'justify-content: space-between; ' +
                'align-items: center;' +
            '">' +
                '<strong style="color: #fff;">🔍 SLN DEBUG PANEL</strong>' +
                '<button id="sln-debug-clear" style="' +
                    'background: #ff0000; ' +
                    'color: #fff; ' +
                    'border: none; ' +
                    'padding: 4px 8px; ' +
                    'cursor: pointer; ' +
                    'font-size: 10px;' +
                '">CLEAR</button>' +
            '</div>' +
            '<div id="sln-debug-content" style="padding: 10px;"></div>' +
        '</div>';
        
        $("body").append(panelHtml);
        
        // Clear button handler
        $("#sln-debug-clear").on("click", function() {
            $("#sln-debug-content").empty();
        });
        
        // Log initialization
        sln_debugLog("🚀 Debug mode initialized", {
            timestamp: new Date().toISOString(),
            url: window.location.href,
            client_id: sln_getClientState().id,
            storage: sln_getClientState().storage,
            localStorage_available: typeof(Storage) !== "undefined",
            cookies_enabled: navigator.cookieEnabled
        });
    }
}

/**
 * Log debug information to visible panel
 */
function sln_debugLog(message, data) {
    if (!sln_isDebugMode()) {
        return;
    }
    
    var timestamp = new Date().toLocaleTimeString('en-US', { 
        hour12: false, 
        hour: '2-digit', 
        minute: '2-digit', 
        second: '2-digit',
        fractionalSecondDigits: 3
    });
    
    // Use jQuery instead of $ shorthand
    var $content = jQuery("#sln-debug-content");
    if ($content.length === 0) {
        return; // Panel not initialized
    }
    
    var $entry = jQuery('<div style="margin-bottom: 10px; padding: 8px; background: #0a0a0a; border-left: 3px solid #00ff00;"></div>');
    $entry.append(jQuery('<div style="color: #888; font-size: 10px; margin-bottom: 4px;"></div>').text(timestamp));
    $entry.append(jQuery('<div style="color: #fff; margin-bottom: 4px;"></div>').append(jQuery('<strong></strong>').text(String(message))));

    if (data) {
        $entry.append(
            jQuery('<pre style="margin: 0; color: #00ff00; font-size: 10px; white-space: pre-wrap; word-wrap: break-word;"></pre>')
                .text(JSON.stringify(data, null, 2))
        );
    }

    $content.append($entry);
    
    // Auto-scroll to bottom
    var panel = document.getElementById("sln-debug-panel");
    if (panel) {
        panel.scrollTop = panel.scrollHeight;
    }
    
    // Also log to console for reference
    console.log("[SLN DEBUG]", message, data);
}
