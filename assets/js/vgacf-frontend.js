jQuery(function($){
  // Guard Flexslider string-commands if no instance yet
  if ($.fn.flexslider && !$.fn.flexslider.__vgacfWrapped) {
    (function(){
      var orig = $.fn.flexslider;
      $.fn.flexslider = function(cmd){
        var hasInstance = !!this.data('flexslider');
        if (typeof cmd === 'string' && !hasInstance) return this;
        try { return orig.apply(this, arguments); } catch(e){ return this; }
      };
      $.fn.flexslider.__vgacfWrapped = true;
    })();
  }

  var $gallery = $('.woocommerce-product-gallery');
  var $form    = $('form.variations_form');
  if(!$gallery.length || !$form.length) return;

  var $wrapper = $gallery.find('.woocommerce-product-gallery__wrapper');
  if(!$wrapper.length) return;

  var originalHtml = $wrapper.html();

  function reinit(){
    try {
      $gallery.trigger('wc-product-gallery-before-init');
      $gallery.wc_product_gallery();
    } catch(e){}
  }

  function teardown(){
    $gallery.find('.zoomImg').remove();
    $gallery.find('.flex-control-nav').remove();
    var $vp = $gallery.find('.flex-viewport');
    if ($vp.length) {
      var $wr = $vp.find('.woocommerce-product-gallery__wrapper');
      $vp.replaceWith($wr);
    }
    $gallery.removeData('flexslider').removeClass('flexslider');
  }

  function swap(html){
    teardown();
    var $w = $gallery.find('.woocommerce-product-gallery__wrapper');
    $w.attr('style','').html(html);
    reinit();
  }

  $(document)
    .off('.vgacf_front')
    .on('found_variation.vgacf_front', 'form.variations_form', function(e, variation){
      if(variation && variation.variation_gallery_html){
        setTimeout(function(){ swap(variation.variation_gallery_html); }, 30);
      } else {
        setTimeout(function(){ swap(originalHtml); }, 30);
      }
    })
    .on('reset_data.vgacf_front', 'form.variations_form', function(){
      setTimeout(function(){ swap(originalHtml); }, 30);
    });
}); 