if (CPBOX_LAYOUT == 1) {
	$('body').addClass('box_layout')
}
if (CPDISPLAY_PRODUCT_VARIANTS == 0) {
	$('.products .thumbnail-container .highlighted-informations').addClass('hidden_variant')
}
if (CPSTICKY_HEADER == 1) {
	function stickyheader(){

		if ($(document).width() <= 991) {
			// ---------------- Fixed header responsive ----------------------
			$(window).bind('scroll', function () {
				if ($(window).scrollTop() > 220) {
					$('.header-top-main').addClass('fixed');
				} else {
					$('.header-top-main').removeClass('fixed');
				}
			});
		}
		else if($(document).width() >= 992)
		{
			$(window).bind('scroll', function () {
				if ($(window).scrollTop() > 320) {
					$('.header-top-main').addClass('fixed');
				} else {
					$('.header-top-main').removeClass('fixed');
				}
			});
		}
	}

	$(document).ready(function(){stickyheader();});
	$(window).resize(function(){stickyheader();});
}