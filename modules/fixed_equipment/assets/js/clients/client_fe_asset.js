
(function(){
  "use strict";

  $("body").on('change', 'select[name="view_issue_closes"]', function () {
    var itemid = $(this).selectpicker('val');
    if (itemid != '') {
      $(window).off('beforeunload');
      
      window.location.href = $(this).val()
    }
  });

})(jQuery);