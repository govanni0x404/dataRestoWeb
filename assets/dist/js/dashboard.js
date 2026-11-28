$(document).ready(function () {
    "use strict"; // Start of use strict

    //first click
    if ('addEventListener' in document) {
        document.addEventListener('DOMContentLoaded', function () {
            FastClick.attach(document.body);
        }, false);
    }

    //back to top
    $('body').append('<div id="toTop" class="btn back-top"><span class="ti-arrow-up"></span></div>');
    $(window).on("scroll", function () {
        if ($(this).scrollTop() !== 0) {
            $('#toTop').fadeIn();
        } else {
            $('#toTop').fadeOut();
        }
    });
    $('#toTop').on("click", function () {
        $("html, body").animate({scrollTop: 0}, 600);
        return false;
    });

    //lobipanel
    // $('.lobidrag').lobiPanel({
    //     sortable: true,
    //     editTitle: {
    //         icon: 'ti-pencil'
    //     },
    //     unpin: {
    //         icon: 'ti-move'
    //     },
    //     reload: {
    //         icon: 'ti-reload'
    //     },
    //     minimize: {
    //         icon: 'ti-minus',
    //         icon2: 'ti-plus'
    //     },
    //     close: {
    //         icon: 'ti-close'
    //     },
    //     expand: {
    //         icon: 'ti-fullscreen',
    //         icon2: 'ti-fullscreen'
    //     }
    // });

    // $('.lobidisable').lobiPanel({
    //     reload: false,
    //     close: false,
    //     editTitle: false,
    //     sortable: true,
    //     unpin: {
    //         icon: 'ti-move'
    //     },
    //     minimize: {
    //         icon: 'ti-minus',
    //         icon2: 'ti-plus'
    //     },
    //     expand: {
    //         icon: 'ti-fullscreen',
    //         icon2: 'ti-fullscreen'
    //     }
    // });


    //footer sticky
    $(window).bind("load", function () {
        var footerHeight = 0,
                $footer = $(".main-footer");

        positionFooter();

        function positionFooter() {

            footerHeight = $footer.height();

            if (($(document.body).height() + (footerHeight)) < $(window).height()) {
                //must stick to bottom
                $footer.css({
                    position: "fixed",
                    bottom: 0,
                    left: 0,
                    right: 0
                });
            } else {
                $footer.attr("style", "");
            }
        }

        $(window).resize(positionFooter);
    });


});
