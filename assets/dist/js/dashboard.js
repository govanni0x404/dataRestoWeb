$(document).ready(function () {
    "use strict"; // Start of use strict

    //first click
    if ('addEventListener' in document) {
        document.addEventListener('DOMContentLoaded', function () {
            FastClick.attach(document.body);
        }, false);
    }

    //back to top
    // 05-12-2026: solo se ve cuando la página ya se bajó (antes se veía siempre, aunque no hubiera nada que desplazar)
    $('body').append('<div id="toTop" class="btn back-top" role="button" tabindex="0" title="Volver arriba" aria-label="Volver arriba"><span class="ti-arrow-up" aria-hidden="true"></span></div>');
    function revisarToTop() { $('#toTop').toggleClass('visible', $(window).scrollTop() > 150); }
    $(window).on("scroll resize", revisarToTop);
    revisarToTop();
    $('#toTop').on('keydown', function (e) { if (e.which === 13 || e.which === 32) { e.preventDefault(); $(this).trigger('click'); } });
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
