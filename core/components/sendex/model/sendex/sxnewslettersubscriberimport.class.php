<?php

require_once dirname(__FILE__) . '/sxsubscribermatch.class.php';
require_once dirname(__FILE__) . '/sxuserprofile.class.php';

/**
 * Parse a free-form list of email addresses into subscriber members (#import).
 *
 * Inactive MODX users are intentionally imported as guest subscribers
 * (user_id = 0) so that the queue actually delivers to them: the queue builder
 * skips subscribers whose modUser is not active. Guest rows are promoted onto
 * the user on activation (existing merge logic). Blocked users are excluded.
 */
class sxNewsletterSubscriberImport
{
    /**
     * @param string $input Raw text: one address per line, or comma/semicolon separated.
     * @param object $xpdo
     * @return array<int,array{user_id:int,username:string,email:string}>
     */
    public static function parseEmails($input, $xpdo)
    {
        $members = array();
        $seen = array();

        $parts = preg_split('/[\r\n,;]+/', (string) $input);
        if (!is_array($parts)) {
            return $members;
        }

        foreach ($parts as $part) {
            $email = sxSubscriberMatch::normalizeEmail($part);
            if ($email === '' || !sxSubscriberMatch::isValidEmail($email)) {
                continue;
            }

            $key = strtolower($email);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $userId = 0;
            $username = $email;
            $skip = false;

            $profiles = array();
            if (method_exists($xpdo, 'getCollection')) {
                $collection = $xpdo->getCollection('modUserProfile', array('email' => $email));
                if (is_array($collection)) {
                    $profiles = $collection;
                }
            }
            if ($profiles === array() && method_exists($xpdo, 'getObject')) {
                $profile = $xpdo->getObject('modUserProfile', array('email' => $email));
                if (is_object($profile)) {
                    $profiles = array($profile);
                }
            }

            $eligibleUser = null;
            $inactiveUser = null;
            foreach ($profiles as $profile) {
                if (!is_object($profile) || !method_exists($profile, 'get')) {
                    continue;
                }
                if ((bool) $profile->get('blocked')) {
                    continue;
                }

                $candidateId = (int) $profile->get('internalKey');
                if ($candidateId <= 0 || !method_exists($xpdo, 'getObject')) {
                    continue;
                }
                $user = $xpdo->getObject('modUser', $candidateId);
                if (!is_object($user) || !method_exists($user, 'get')) {
                    continue;
                }

                $username = (string) $user->get('username');
                if ($username === '') {
                    $username = $email;
                }

                if (sxUserProfile::isActiveUser($user)) {
                    $eligibleUser = $user;
                    break;
                }
                if ($inactiveUser === null) {
                    $inactiveUser = $user;
                }
            }

            // Blocked-only profiles: exclude the address entirely.
            if ($profiles !== array() && $eligibleUser === null && $inactiveUser === null) {
                $hasBlocked = false;
                foreach ($profiles as $profile) {
                    if (is_object($profile) && method_exists($profile, 'get') && (bool) $profile->get('blocked')) {
                        $hasBlocked = true;
                        break;
                    }
                }
                if ($hasBlocked) {
                    $skip = true;
                }
            }

            if ($skip) {
                continue;
            }

            if ($eligibleUser !== null) {
                $userId = (int) $eligibleUser->get('id');
            } elseif ($inactiveUser !== null) {
                $userId = 0;
            }

            $members[] = array(
                'user_id'  => $userId,
                'username' => $username,
                'email'    => $email,
            );
        }

        return $members;
    }
}
