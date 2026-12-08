<?php

require_once dirname(__FILE__) . '/sxunsubscriberesolve.class.php';
require_once dirname(__FILE__) . '/sxunsubscriberequest.class.php';

/**
 * Confirm or execute a code unsubscribe (#180).
 *
 * Kept out of the snippet so GET (confirm only), one-click POST and form POST
 * can be tested without a full MODX page context.
 */
class sxUnsubscribeFlow
{
    /**
     * @param object $modx
     * @param object $newsletter sxNewsletter used by the snippet
     * @param string $code
     * @param string $mode sxUnsubscribeRequest::MODE_*
     * @param string $source snippet|ajax
     * @return array{newsletter:object,message:string,error:int,confirm:bool,unsubscribed:bool}
     */
    public static function handle($modx, $newsletter, $code, $mode, $source = 'snippet')
    {
        $result = array(
            'newsletter'   => $newsletter,
            'message'      => '',
            'error'        => 0,
            'confirm'      => false,
            'unsubscribed' => false,
        );

        $target = sxUnsubscribeResolve::forCode($modx, $code, $newsletter);
        if ($target) {
            $newsletter = $target;
            $result['newsletter'] = $target;
        }

        if ($mode === sxUnsubscribeRequest::MODE_CONFIRM) {
            // Prefetch-safe: a plain GET never removes the subscriber (#180).
            $result['confirm'] = true;
            if (!$target) {
                $result['message'] = $modx->lexicon('sendex_subscriber_err_remove');
                $result['error'] = 1;
            }

            return $result;
        }

        $response = $newsletter->unSubscribe($code, $source);
        if ($response === true) {
            $result['message'] = $modx->lexicon('sendex_subscribe_email_unsubscribed');
            $result['unsubscribed'] = true;
        } else {
            $result['message'] = is_string($response)
                ? $response
                : $modx->lexicon('sendex_subscriber_err_remove');
            $result['error'] = 1;
        }

        return $result;
    }
}
