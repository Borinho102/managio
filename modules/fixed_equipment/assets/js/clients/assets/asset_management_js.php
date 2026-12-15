<script type="text/javascript">
    $("body").on('change', 'select[name="view_issue_closes"]', function () {
        "use strict";

        var itemid = $(this).selectpicker('val');
        if (itemid != '') {
            window.location.href = $(this).val()
            
        }
    });
</script>