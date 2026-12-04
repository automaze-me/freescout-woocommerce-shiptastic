/**
 * WooCommerce Shiptastic — "Shipments" sidebar panel.
 */

var wcst_customer_emails = [];

function initWcShiptastic(customer_emails, load)
{
    wcst_customer_emails = Array.isArray(customer_emails) ? customer_emails : [];

    $(document).ready(function() {
        if (load) {
            wcstLoad(0);
        }

        // Delegated: the panel body is replaced on every load.
        $(document).on('click', '#wcst-shipments .wcst-refresh a', function(e) {
            e.preventDefault();
            wcstLoad(1);
        });
    });
}

/**
 * FreeScout sizes the conversation page to the sidebar only on page load and
 * once two seconds later. Anything the sidebar gains after that is cut off
 * and cannot be scrolled to, so measure again after every change to the panel.
 */
function wcstAdjustSidebar()
{
    if (typeof(adjustCustomerSidebarHeight) == 'function' && $('#conv-layout-customer').length) {
        adjustCustomerSidebarHeight();
    }
}

function wcstLoad(refresh)
{
    var panel = $('#wcst-shipments');
    panel.addClass('wcst-loading');

    fsAjax({
            action: 'shipments',
            customer_emails: wcst_customer_emails,
            mailbox_id: getGlobalAttr('mailbox_id'),
            refresh: refresh ? 1 : 0
        },
        laroute.route('woocommerceshiptastic.ajax'),
        function(response) {
            if (response && response.status == 'success' && response.html) {
                panel.html(response.html);
            } else {
                var msg = (response && response.msg) ? response.msg : Lang.get("messages.error_occurred");
                panel.find('.wcst-error').text(msg).show();
            }
            panel.removeClass('wcst-loading');
            wcstAdjustSidebar();
        }, true,
        function() {
            // Transport/server failure: leave the panel usable (error line + Refresh).
            panel.find('.wcst-error').text(Lang.get("messages.ajax_error")).show();
            panel.removeClass('wcst-loading');
            wcstAdjustSidebar();
        }
    );
}
