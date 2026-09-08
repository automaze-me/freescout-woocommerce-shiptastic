<?php

namespace Modules\WooCommerceShiptastic\Http\Controllers;

use App\Customer;
use App\Email;
use App\Mailbox;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\WooCommerceShiptastic\Services\ShipmentsPanel;

class WooCommerceShiptasticController extends Controller
{
    /**
     * Ajax controller.
     */
    public function ajax(Request $request)
    {
        $response = [
            'status' => 'error',
            'msg'    => '',
        ];

        $auth_user = auth()->user();

        switch ($request->action) {

            case 'shipments':
                if (!\Module::isActive('woocommerce')) {
                    $response['msg'] = __('Shipments could not be loaded');
                    break;
                }

                $mailbox = null;
                if ($request->mailbox_id) {
                    $mailbox = Mailbox::find($request->mailbox_id);

                    if ($mailbox && !$auth_user->can('view', $mailbox)) {
                        \Log::error('[WooCommerceShiptastic] Inaccessible mailbox: '.(is_scalar($request->mailbox_id) ? $request->mailbox_id : 'invalid'));
                        $response['msg'] = __('Shipments could not be loaded');
                        break;
                    }
                }

                if (!\WooCommerce::isApiEnabled() && !\WooCommerce::isMailboxApiEnabled($mailbox)) {
                    $response['msg'] = __('Shipments could not be loaded');
                    break;
                }

                $customer_emails = \Eventy::filter('woocommerce.customer_emails', (array) $request->customer_emails, $mailbox, $request->conversation_id);
                $customer_emails = $this->authorizedEmails(collect($customer_emails)->all(), $auth_user);

                if ($customer_emails === null) {
                    $response['msg'] = __('Shipments could not be loaded');
                    break;
                }

                $panel = ShipmentsPanel::load($customer_emails, $mailbox, (bool) $request->refresh);

                $response['html'] = \View::make('woocommerceshiptastic::partials/shipments_list', [
                    'groups' => $panel['groups'],
                    'load'   => false,
                ])->render();

                $response['status'] = 'success';
                break;

            default:
                $response['msg'] = 'Unknown action';
                break;
        }

        if ($response['status'] == 'error' && empty($response['msg'])) {
            $response['msg'] = 'Unknown error occurred';
        }

        return \Response::json($response);
    }

    /**
     * Sanitize the requested emails and make sure each belongs to a customer
     * the current user may view. Null when any check fails.
     *
     * @return string[]|null
     */
    private function authorizedEmails(array $emails, $auth_user)
    {
        $emails = array_filter($emails, 'is_string');
        $result = [];

        foreach ($emails as $email) {
            $email = Email::sanitizeEmail($email);
            if (!$email) {
                continue;
            }

            $customer = Customer::getByEmail($email);
            if (!$customer) {
                \Log::error('[WooCommerceShiptastic] Customer not found: '.$email);
                return null;
            }
            if (!$auth_user->can('view', $customer)) {
                \Log::error('[WooCommerceShiptastic] Customer not accessible for current user: '.$email);
                return null;
            }

            $result[] = $email;
        }

        return $result;
    }
}
