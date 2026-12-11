<?php

/** @var array $scriptProperties */

/** @var Sendex $Sendex */

$corePath = $modx->getOption(
    'sendex_core_path',
    null,
    $modx->getOption('core_path') . 'components/sendex/'
);
$Sendex = $modx->getService('sendex', 'Sendex', $corePath . 'model/sendex/', $scriptProperties);
if (!($Sendex instanceof Sendex)) {
    return '';
}

require_once $corePath . 'model/sendex/sxuserprofile.class.php';
require_once $corePath . 'model/sendex/sxunsubscriberesolve.class.php';
require_once $corePath . 'model/sendex/sxunsubscriberequest.class.php';
require_once $corePath . 'model/sendex/sxunsubscribeflow.class.php';
require_once $corePath . 'model/sendex/sxsubscribeconfirm.class.php';
require_once $corePath . 'model/sendex/sxsubscribeajaxresponse.class.php';
require_once $corePath . 'model/sendex/sxsubscribecsrf.class.php';
require_once $corePath . 'model/sendex/sxsubscribeflash.class.php';
require_once $corePath . 'model/sendex/sxsubscriberegistry.class.php';
require_once $corePath . 'model/sendex/sxsubscribermatch.class.php';

$tplSubscribeAuth = $modx->getOption('tplSubscribeAuth', $scriptProperties, 'tpl.Sendex.subscribe.auth');
$tplSubscribeGuest = $modx->getOption('tplSubscribeGuest', $scriptProperties, 'tpl.Sendex.subscribe.guest');
$tplUnsubscribe = $modx->getOption('tplUnsubscribe', $scriptProperties, 'tpl.Sendex.unsubscribe');
$tplConfirm = $modx->getOption('tplConfirm', $scriptProperties, 'tpl.Sendex.confirm');
$tplActivate = $modx->getOption('tplActivate', $scriptProperties, 'tpl.Sendex.activate');
if (empty($linkTTL)) {
    $linkTTL = 1800;
}
$requireConfirm = sxSubscribeConfirm::isRequired($modx, $scriptProperties);
$confirmRateLimit = sxSubscribeConfirm::rateLimitSeconds($modx, $scriptProperties);
$widgetKey = trim((string) $modx->getOption('widgetKey', $scriptProperties, ''));
$csrfRequired = sxSubscribeCsrf::isRequired($modx, $scriptProperties);
$loadJs = sxSubscribeAjaxResponse::parseEnabled(
    $modx->getOption('loadJs', $scriptProperties, true),
    true
);
$isAjax = sxSubscribeAjaxResponse::isRequest($scriptProperties);

if (empty($id) || !$newsletter = $modx->getObject('sxNewsletter', $id)) {
    return $modx->lexicon('sendex_newsletter_err_ns');
}

/** @var sxNewsletter $newsletter */
// Code unsubscribe must run even when the page snippet's newsletter is inactive (#163).
$isCodeUnsubscribeRequest = sxSubscribeAjaxResponse::isCodeUnsubscribeRequest($_REQUEST);
if (!$newsletter->active && empty($showInactive) && !$isCodeUnsubscribeRequest) {
    return $modx->lexicon('sendex_newsletter_err_disabled');
}

// #180: a plain GET from the letter only shows the confirmation form; mail
// link scanners (Safe Links, Mimecast) must not unsubscribe the recipient.
// The packaged snippet property defaults to '' ("use the system setting"),
// so an empty per-widget value falls through to sendex_unsubscribe_require_confirm (#287).
$unsubscribeConfirmValue = $modx->getOption('sendex_unsubscribe_require_confirm', $scriptProperties, '');
if ($unsubscribeConfirmValue === '' || $unsubscribeConfirmValue === null) {
    $unsubscribeConfirmValue = $modx->getOption('sendex_unsubscribe_require_confirm', null, true);
}
$requireUnsubscribeConfirm = sxSubscribeAjaxResponse::parseEnabled($unsubscribeConfirmValue, true);
$unsubscribeMode = sxUnsubscribeRequest::mode($_REQUEST, $_SERVER, $requireUnsubscribeConfirm);
$isOneClickUnsubscribe = $unsubscribeMode === sxUnsubscribeRequest::MODE_ONE_CLICK;
$showUnsubscribeConfirm = false;
$showConfirmForm = false;

// Shared widget placeholders: initial render and code-unsubscribe path.
$widgetPlaceholders = function (array $fields) use ($modx, $widgetKey, $csrfRequired) {
    return array_merge($fields, array(
        'message'    => '',
        'class'      => '',
        'error'      => 0,
        'widget_key' => $widgetKey,
        'csrf_token' => $csrfRequired ? sxSubscribeCsrf::token($modx) : '',
    ));
};

$placeholders = $widgetPlaceholders($newsletter->toArray());

$newsletterId = (int) $id;
$handlesRequest = !empty($_REQUEST['sx_action'])
    && sxSubscribeAjaxResponse::matchesRequest($newsletterId, $widgetKey, $_REQUEST);
if (
    $handlesRequest
    && $isCodeUnsubscribeRequest
    && !sxSubscribeAjaxResponse::claimCodeUnsubscribeHandling()
) {
    $handlesRequest = false;
}

// Restore a previously flashed result from a PRG redirect (non-AJAX GET)
// so the success/error message survives a browser refresh without
// re-submitting the POST action.
// Only a signed token issued by Sendex is trusted, and it must belong to
// this newsletter + widget instance: raw ?sx_message=... is ignored and
// other widgets on the page do not repeat the message (#183).
if (!$isAjax && !$handlesRequest) {
    $flash = sxSubscribeFlash::restore($modx, $_GET, $newsletterId, $widgetKey);
    if ($flash !== null) {
        $placeholders['message'] = htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8');
        $allowedClasses = array(
            '',
            'sendex-error',
            (string) $modx->getOption('msgClass', $scriptProperties, 'active'),
        );
        $placeholders['class'] = in_array($flash['class'], $allowedClasses, true)
            ? $flash['class']
            : '';
        $placeholders['error'] = !empty($flash['error']) ? 1 : 0;
        $placeholders['sx_subscribed'] = !empty($flash['subscribed']) ? 1 : 0;
        $placeholders['sx_confirmed'] = !empty($flash['confirmed']) ? 1 : 0;
        $placeholders['sx_unsubscribed'] = !empty($flash['unsubscribed']) ? 1 : 0;
    }
}
$isAuthenticated = $modx->user->isAuthenticated($modx->context->key);
if ($isAuthenticated) {
    $placeholders = sxUserProfile::authenticatedPlaceholders($modx, $modx->user, $placeholders);
}

if ($handlesRequest) {
    $params = $_GET;
    unset($params[$modx->getOption('request_param_alias')]);
    unset($params[$modx->getOption('request_param_id')]);
    unset(
        $params['sx_flash'],
        $params['sx_message'],
        $params['sx_class'],
        $params['sx_error'],
        $params['sx_subscribed'],
        $params['sx_confirmed'],
        $params['sx_unsubscribed']
    );
    $eventSource = $isAjax ? 'ajax' : 'snippet';
    $action = (string) $modx->getOption('sx_action', $_REQUEST, '');
    $method = strtoupper((string) $modx->getOption('REQUEST_METHOD', $_SERVER, 'GET'));
    $mustValidateCsrf = $csrfRequired
        && in_array($action, array('subscribe', 'unsubscribe'), true)
        && !$isCodeUnsubscribeRequest;
    if ($mustValidateCsrf && !sxSubscribeCsrf::isValid($modx->getOption('sendex_csrf', $_REQUEST, ''), $modx)) {
        $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_csrf');
        $placeholders['error'] = 1;
    }

    if (empty($placeholders['message'])) {
        switch ($action) {
            case 'subscribe':
                if ($isAuthenticated && $modx->user->id) {
                    $response = $newsletter->subscribe($modx->user->id, '', $eventSource);
                    if ($response !== true) {
                        $placeholders['message'] = is_string($response)
                            ? $response
                            : $modx->lexicon('sendex_subscribe_err_email_wrong');
                        $placeholders['error'] = 1;
                    } else {
                        $placeholders['message'] = $modx->lexicon('sendex_subscribe_email_subscribed');
                        $params['sx_subscribed'] = 1;
                    }
                } elseif (!empty($_REQUEST['email'])) {
                    $email = trim((string) $modx->getOption('email', $_REQUEST, ''));
                    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
                    $guestStartedAt = microtime(true);
                    // Guest branch: never pass mgr session user id when web is anonymous (#164).
                    // Anonymous confirm flow takes the locked rate-limit claim before any
                    // registry write (#271): checkEmail() stores the confirm hash, and a
                    // denied claim must not leave orphan hashes behind. Authenticated
                    // requests keep the previous order (session-bound, no guest abuse).
                    $preClaimed = false;
                    $claimOwner = '';
                    if ($requireConfirm && !$isAuthenticated) {
                        if (!sxSubscriberMatch::isValidEmail($email)) {
                            $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_email_wrong');
                            $placeholders['error'] = 1;
                        } elseif (sxSubscribeRegistry::claimConfirmRateLimit($modx, $email, $confirmRateLimit, $newsletterId, $clientIp)) {
                            $preClaimed = true;
                            $claimOwner = sxSubscribeRegistry::lastClaimToken();
                        } else {
                            $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_rate_limited');
                            $placeholders['error'] = 1;
                        }
                    }
                    $releasePreClaim = function () use ($modx, $email, $newsletterId, $clientIp, $preClaimed, $claimOwner) {
                        if ($preClaimed) {
                            sxSubscribeRegistry::releaseConfirmRateLimit($modx, $email, $newsletterId, $clientIp, $claimOwner);
                        }
                    };
                    if (empty($placeholders['message'])) {
                        $guestResult = $newsletter->subscribeGuest(
                            $email,
                            $isAuthenticated ? (int) $modx->user->id : 0,
                            $linkTTL,
                            $requireConfirm
                        );
                        if ($guestResult['status'] === 'already') {
                            // #182: guests get the same answer as after a confirmation
                            // request, so the form cannot enumerate list membership.
                            // No second confirmation email is sent. The claim was
                            // already taken above for anonymous guests (#271).
                            $alreadyOutcome = sxSubscribeConfirm::alreadySubscribedOutcome(
                                $modx,
                                $email,
                                $confirmRateLimit,
                                $newsletterId,
                                $clientIp,
                                $isAuthenticated,
                                $preClaimed
                            );
                            $placeholders['message'] = $alreadyOutcome['message'];
                            $placeholders['error'] = $alreadyOutcome['error'];
                            if ($alreadyOutcome['subscribed']) {
                                $params['newsletter_id'] = $newsletterId;
                                $params['sx_subscribed'] = 1;
                            }
                        } elseif ($guestResult['status'] === 'invalid') {
                            $releasePreClaim();
                            $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_email_wrong');
                            $placeholders['error'] = 1;
                        } elseif ($guestResult['status'] === 'subscribed') {
                            $placeholders['message'] = $modx->lexicon('sendex_subscribe_email_confirmed');
                            $params['sx_confirmed'] = 1;
                        } elseif ($guestResult['status'] === 'error') {
                            $releasePreClaim();
                            $placeholders['message'] = $guestResult['message'];
                            $placeholders['error'] = 1;
                        } elseif ($guestResult['status'] === 'confirm') {
                            // Locked claim: per newsletter + optional IP window (#181).
                            // Anonymous guests claimed it before the hash existed (#271).
                            $claimed = $preClaimed;
                            if (!$claimed) {
                                $claimed = sxSubscribeRegistry::claimConfirmRateLimit(
                                    $modx,
                                    $email,
                                    $confirmRateLimit,
                                    $newsletterId,
                                    $clientIp
                                );
                                $claimOwner = sxSubscribeRegistry::lastClaimToken();
                            }
                            if (!$claimed) {
                                // Authenticated fallback minted the hash before
                                // claiming: a denied claim must not leave it usable.
                                sxSubscribeRegistry::consume($modx, $guestResult['hash']);
                                $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_rate_limited');
                                $placeholders['error'] = 1;
                            } else {
                                $params['hash'] = $guestResult['hash'];
                                $params['sx_action'] = 'confirm';
                                $params['newsletter_id'] = $newsletterId;
                                try {
                                    $placeholders['link'] = $modx->makeUrl(
                                        $modx->resource->id,
                                        $modx->context->key,
                                        $params,
                                        'full'
                                    );
                                    if ($placeholders['link'] === false || $placeholders['link'] === '') {
                                        // A broken activation link must not be mailed
                                        // out as success (#308).
                                        $response = 'could not build confirmation link';
                                    } else {
                                        $placeholders['email_body'] = $modx->getChunk($tplActivate, $placeholders);
                                        $response = $Sendex->sendEmail($email, $placeholders);
                                    }
                                } catch (Throwable $e) {
                                    $response = $e->getMessage();
                                }
                                if ($response !== true) {
                                    // The hash was minted for this send only: consume
                                    // it so a failed attempt leaves nothing usable
                                    // behind. Anonymous failures keep the claim (#310);
                                    // authenticated ones release it for immediate retry.
                                    sxSubscribeRegistry::consume($modx, $guestResult['hash']);
                                    if ($isAuthenticated) {
                                        sxSubscribeRegistry::releaseConfirmRateLimit($modx, $email, $newsletterId, $clientIp, $claimOwner);
                                    }
                                    // Anonymous failures keep the claim (#310): releasing
                                    // it made a second probe distinguishable (new address
                                    // re-claims fine, already-subscribed hits the limit).
                                    $modx->log(
                                        MODX_LOG_LEVEL_ERROR,
                                        '[Sendex] confirmation email send failed for newsletter '
                                        . (int) $newsletterId . ': '
                                        . (is_string($response) && $response !== '' ? $response : 'unknown error')
                                    );
                                    if ($isAuthenticated) {
                                        $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_email_send');
                                        $placeholders['error'] = 1;
                                    } else {
                                        // Uniform guest answer (#273): a distinct SMTP-error
                                        // here would reveal that the address was NOT
                                        // subscribed yet. The failure is in the server
                                        // log above; the claim intentionally stays in
                                        // force until the window expires (#310).
                                        $placeholders['message'] = $modx->lexicon('sendex_subscribe_email_subscribed');
                                        $params['sx_subscribed'] = 1;
                                    }
                                } else {
                                    $placeholders['message'] = $modx->lexicon('sendex_subscribe_email_subscribed');
                                    $params['sx_subscribed'] = 1;
                                }
                            }
                        }
                    }
                    if ($requireConfirm && !$isAuthenticated) {
                        // Timing equalization (#273): the already-subscribed
                        // branch never renders/sends mail, the confirm branch
                        // does — without padding, response time alone enumerates
                        // list membership. Pad every anonymous confirm-mode
                        // guest response to a common minimum with jitter; a
                        // slow SMTP still takes longer, but the fast-path
                        // oracle (the repeatable one) is closed. 750ms floor
                        // sits above typical no-mail handling (~50-150ms) and
                        // fast local/remote SMTP round-trips.
                        $minResponseSeconds = 0.75;
                        $maxJitterMs = 250;
                        try {
                            $jitterMs = random_int(0, $maxJitterMs);
                        } catch (Throwable $e) {
                            $jitterMs = 0;
                        }
                        $elapsed = microtime(true) - $guestStartedAt;
                        $target = $minResponseSeconds + ($jitterMs / 1000);
                        if ($elapsed < $target) {
                            usleep((int) (($target - $elapsed) * 1000000));
                        }
                    }
                } else {
                    $placeholders['message'] = $modx->lexicon('sendex_subscribe_err_email_ns');
                    $placeholders['error'] = 1;
                }
                unset($params['email'], $params['hash']);
                break;
            case 'confirm':
                if (!empty($_REQUEST['hash'])) {
                    if ($method !== 'POST') {
                        // Prefetch-safe (#274), mirroring #180 unsubscribe: a plain
                        // GET/HEAD (mail scanners prefetch confirmation links at
                        // delivery) only renders the confirmation form; the hash
                        // is consumed solely by the explicit POST below.
                        $showConfirmForm = true;
                        // The hash travels into a hidden input: keep request data
                        // from breaking out of the attribute (#180 pattern).
                        $placeholders['hash'] = htmlspecialchars((string) $_REQUEST['hash'], ENT_QUOTES, 'UTF-8');
                        unset($params['hash']);
                    } else {
                        $response = $newsletter->confirmEmail($_REQUEST['hash']);
                        if ($response === true) {
                            $placeholders['message'] = $modx->lexicon('sendex_subscribe_email_confirmed');
                            $params['sx_confirmed'] = 1;
                        } else {
                            $placeholders['message'] = is_string($response)
                                ? $response
                                : $modx->lexicon('sendex_subscribe_err_email_wrong');
                            $placeholders['error'] = 1;
                        }
                        unset($params['hash']);
                    }
                }
                break;
            case 'unsubscribe':
                $code = isset($_REQUEST['code']) && is_string($_REQUEST['code'])
                    ? trim($_REQUEST['code'])
                    : '';
                if ($code !== '') {
                    $unsubscribeResult = sxUnsubscribeFlow::handle(
                        $modx,
                        $newsletter,
                        $code,
                        $unsubscribeMode,
                        $eventSource
                    );
                    $newsletter = $unsubscribeResult['newsletter'];
                    $placeholders = $widgetPlaceholders($newsletter->toArray());
                    // Request data must not break out of the hidden input (#180).
                    $placeholders['code'] = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
                    if ($isAuthenticated) {
                        $placeholders = sxUserProfile::authenticatedPlaceholders(
                            $modx,
                            $modx->user,
                            $placeholders
                        );
                    }
                    if ($unsubscribeResult['message'] !== '') {
                        $placeholders['message'] = $unsubscribeResult['message'];
                        $placeholders['error'] = $unsubscribeResult['error'];
                    }

                    if ($unsubscribeResult['confirm']) {
                        $showUnsubscribeConfirm = true;
                        break;
                    }

                    if ($unsubscribeResult['unsubscribed']) {
                        $params['sx_unsubscribed'] = 1;
                    }
                    if ($isOneClickUnsubscribe) {
                        // RFC 8058 expects a 2xx response, not a redirect (#180).
                        return $placeholders['message'];
                    }
                }
                unset($params['code'], $params['newsletter_id']);
                break;
        }
    }

    unset($params['sx_action']);
    if (!$isAjax && $handlesRequest && !$showUnsubscribeConfirm && !$showConfirmForm) {
        if (empty($modx->resource)) {
            $modx->log(
                MODX_LOG_LEVEL_ERROR,
                '[Sendex] Cannot redirect: $modx->resource is null'
            );
        } else {
            $flashToken = sxSubscribeFlash::encode(
                $modx,
                array(
                    'message'      => $placeholders['message'],
                    'class'        => $placeholders['class'],
                    'error'        => $placeholders['error'],
                    'subscribed'   => !empty($params['sx_subscribed']),
                    'confirmed'    => !empty($params['sx_confirmed']),
                    'unsubscribed' => !empty($params['sx_unsubscribed']),
                ),
                $newsletterId,
                $widgetKey
            );
            if ($flashToken !== '') {
                $params['sx_flash'] = $flashToken;
            } elseif (
                !empty($placeholders['message'])
                || !empty($placeholders['error'])
                || !empty($params['sx_subscribed'])
                || !empty($params['sx_confirmed'])
                || !empty($params['sx_unsubscribed'])
            ) {
                $modx->log(
                    MODX_LOG_LEVEL_ERROR,
                    '[Sendex] PRG flash token could not be issued; the message will not survive the redirect'
                );
            }
            unset(
                $params['sx_message'],
                $params['sx_class'],
                $params['sx_error'],
                $params['sx_subscribed'],
                $params['sx_confirmed'],
                $params['sx_unsubscribed'],
                $params['email'],
                $params['hash'],
                $params['code']
            );

            $url = $modx->makeUrl(
                $modx->resource->id,
                $modx->context->key,
                $params,
                'full'
            );
            if ($url !== '' && $url !== false) {
                $modx->sendRedirect($url);
            } else {
                $modx->log(
                    MODX_LOG_LEVEL_ERROR,
                    '[Sendex] makeUrl() returned an empty URL; falling back to render'
                );
            }
        }
    }
}

if (!empty($placeholders['message'])) {
    $placeholders['class'] = !empty($placeholders['error'])
        ? 'sendex-error'
        : $modx->getOption('msgClass', $scriptProperties, 'active');
}

if ($showConfirmForm) {
    // Confirmation link opened with GET/HEAD: render the form instead of the
    // guest subscribe form; POSTing it executes the confirmation (#274).
    $output = $modx->getChunk($tplConfirm, $placeholders);
} elseif ($showUnsubscribeConfirm) {
    // Email unsubscribe link: show the confirmation form instead of the guest subscribe form (#180).
    $output = $modx->getChunk($tplUnsubscribe, $placeholders);
} elseif ($isAuthenticated && ($subscriberId = $newsletter->isSubscribed($modx->user->id))) {
    if ($subscriber = $modx->getObject('sxSubscriber', $subscriberId)) {
        $placeholders = array_merge($subscriber->toArray(), $placeholders);
    }
    $output = $modx->getChunk($tplUnsubscribe, $placeholders);
} else {
    $output = $isAuthenticated
        ? $modx->getChunk($tplSubscribeAuth, $placeholders)
        : $modx->getChunk($tplSubscribeGuest, $placeholders);
}

if ($isAjax && $handlesRequest) {
    sxSubscribeAjaxResponse::send($placeholders, $output);
}

if ($loadJs && !defined('SENDEX_FRONTEND_JS')) {
    define('SENDEX_FRONTEND_JS', true);
    $modx->regClientStartupHTMLBlock(
        '<script>window.SendexFormMessages = window.SendexFormMessages || {};'
        . 'window.SendexFormMessages.requestFailed = '
        . json_encode($modx->lexicon('sendex_request_failed'))
        . ';</script>'
    );
    $modx->regClientScript(
        $modx->getOption('assets_url') . 'components/sendex/js/web/sendex.js'
    );
}

return $output;
