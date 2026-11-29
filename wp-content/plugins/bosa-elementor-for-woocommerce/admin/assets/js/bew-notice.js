jQuery(document).ready(function($){
	 //Admin Page Notice
    $(document).on( 'click', '.bew-maybe-later', function() {
        $(document).find('.bew-rating-notice').slideUp();
         $.ajax({
            url: BEW_NOTICE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_NOTICE.nonce,
                action: 'bew_rating_maybe_later',
            },
        });
    });

    $(document).on( 'click', '.bew-rate-plugin', function() {
        $(document).find('.bew-rating-notice').slideUp();
         $.ajax({
            url: BEW_NOTICE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_NOTICE.nonce,
                action: 'bew_rating_rate_dismiss',
            },
        });
    });

    // The X in the corner hides the notice for 30 days, same as its "Dismiss" link.
    // WordPress already fades the notice out; this makes it stay hidden.
    $(document).on( 'click', '.bew-rating-notice .notice-dismiss', function() {
        $.ajax({
            url: BEW_NOTICE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_NOTICE.nonce,
                action: 'bew_rating_top_dismiss',
            },
        });
    });

    //BEW Pro Admin Page Notice
    $(document).on( 'click', '.bew-remind-me-later', function() {
        $(document).find('.bew-pro-notice').slideUp();
         $.ajax({
            url: BEW_UPGRADE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_UPGRADE.nonce,
                action: 'bew_remind_me_later',
            },
        });
    });
    $(document).on( 'click', '#bew-upgrade-dismiss', function() {
        $(document).find('.bew-pro-notice').slideUp();
         $.ajax({
            url: BEW_UPGRADE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_UPGRADE.dismiss_nonce,
                action: 'bew_upgrade_notice_dismiss',
            },
        });
    });
    // The X in the corner does what "Dismiss" does: hide the notice for 30 days.
    $(document).on( 'click', '.bew-pro-notice .notice-dismiss', function() {
        $.ajax({
            url: BEW_UPGRADE.ajaxurl,
            type: 'POST',
            data: {
                nonce: BEW_UPGRADE.dismiss_nonce,
                action: 'bew_upgrade_notice_dismiss',
            },
        });
    });

});