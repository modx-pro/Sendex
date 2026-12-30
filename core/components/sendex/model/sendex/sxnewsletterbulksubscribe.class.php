<?php

require_once dirname(__FILE__) . '/sxsubscribercode.class.php';
require_once dirname(__FILE__) . '/sxsubscribermatch.class.php';

/**
 * Shared bulk-subscribe logic used by group and import paths (#70, #import).
 */
class sxNewsletterBulkSubscribe
{
    /** @var int */
    public const INSERT_CHUNK = 500;

    /**
     * @param sxNewsletter $newsletter
     * @param array<int,array{user_id:int,username:string,email:string}> $members
     * @return array{added:int,errors:string[]}
     */
    public static function subscribeMembers(sxNewsletter $newsletter, array $members)
    {
        $xpdo = $newsletter->xpdo;
        $newsletterId = (int) $newsletter->get('id');

        if ($members === array()) {
            return array('added' => 0, 'errors' => array());
        }

        $existing = self::fetchExistingSubscribers($xpdo, $newsletterId, $members);

        $plan = self::plan($members, $newsletterId, $existing, $xpdo);
        $errors = $plan['errors'];

        if ($plan['promote'] !== array()) {
            $errors = array_merge($errors, self::promoteGuestRows($xpdo, $plan['promote']));
        }

        $inserted = 0;
        if ($plan['insert'] !== array()) {
            $bulkResult = self::bulkInsert($xpdo, $newsletterId, $plan['insert']);
            $errors = array_merge($errors, $bulkResult['errors']);
            $inserted = (int) $bulkResult['inserted'];
        }

        $added = $inserted + count($plan['promote']);

        return array('added' => $added, 'errors' => $errors);
    }

    /**
     * @param object $xpdo
     * @param int $newsletterId
     * @param array<int,array{user_id:int,username:string,email:string}> $members
     * @return sxSubscriber[]
     */
    public static function fetchExistingSubscribers($xpdo, $newsletterId, array $members)
    {
        $userIds = array();
        $emails = array();
        foreach ($members as $member) {
            $userId = (int) $member['user_id'];
            if ($userId > 0) {
                $userIds[] = $userId;
            }
            $email = sxSubscriberMatch::normalizeEmail($member['email']);
            if ($email !== '') {
                $emails[] = $email;
            }
        }

        $userIds = array_values(array_unique($userIds));
        $seenEmails = array();
        $uniqueEmails = array();
        foreach ($emails as $email) {
            $key = strtolower((string) $email);
            if (isset($seenEmails[$key])) {
                continue;
            }
            $seenEmails[$key] = true;
            $uniqueEmails[] = $email;
        }
        $emails = $uniqueEmails;
        if ($userIds === array() && $emails === array()) {
            return array();
        }

        $criteria = array(
            'newsletter_id' => (int) $newsletterId,
        );
        if ($userIds !== array() && $emails !== array()) {
            $criteria[] = array(
                'user_id:IN' => $userIds,
                'OR:email:IN' => $emails,
            );
        } elseif ($userIds !== array()) {
            $criteria['user_id:IN'] = $userIds;
        } else {
            $criteria['email:IN'] = $emails;
        }

        $existing = $xpdo->getCollection('sxSubscriber', $criteria);
        return is_array($existing) ? $existing : array();
    }

    /**
     * @param array<int,array{user_id:int,username:string,email:string}> $members
     * @param int $newsletterId
     * @param sxSubscriber[] $existing
     * @param object $xpdo
     * @return array{insert:array<int,array{user_id:int,username:string,email:string}>,promote:array<int,array{subscriber_id:int,user_id:int,username:string}>,errors:string[]}
     */
    public static function plan(array $members, $newsletterId, array $existing, $xpdo)
    {
        $newsletterId = (int) $newsletterId;
        $insert = array();
        $promote = array();
        $errors = array();

        foreach ($members as $member) {
            $userId = (int) $member['user_id'];
            $email = sxSubscriberMatch::normalizeEmail($member['email']);
            $username = (string) $member['username'];

            if (!sxSubscriberMatch::isValidEmail($email)) {
                $errors[] = $username . ': ' . $xpdo->lexicon('sendex_subscriber_err_email');
                continue;
            }

            $action = self::resolveAction($newsletterId, $userId, $email, $existing);
            if ($action === 'skip') {
                continue;
            }
            if ($action === 'insert') {
                $insert[] = array(
                    'user_id'  => $userId,
                    'username' => $username,
                    'email'    => $email,
                );
                continue;
            }

            $promote[] = array(
                'subscriber_id' => $action['subscriber_id'],
                'user_id'       => $userId,
                'username'      => $username,
            );
        }

        return array(
            'insert'  => $insert,
            'promote' => $promote,
            'errors'  => $errors,
        );
    }

    /**
     * @param int $newsletterId
     * @param int $userId
     * @param string $email
     * @param sxSubscriber[] $existing
     * @return string|array{type:string,subscriber_id:int}
     */
    protected static function resolveAction($newsletterId, $userId, $email, array $existing)
    {
        foreach ($existing as $subscriber) {
            $matches = sxSubscriberMatch::rowMatches(
                $newsletterId,
                $userId,
                $email,
                (int) $subscriber->get('newsletter_id'),
                (int) $subscriber->get('user_id'),
                (string) $subscriber->get('email')
            );
            if (!$matches) {
                continue;
            }

            if ($userId > 0 && (int) $subscriber->get('user_id') === 0) {
                return array(
                    'type'          => 'promote',
                    'subscriber_id' => (int) $subscriber->get('id'),
                );
            }

            return 'skip';
        }

        return 'insert';
    }

    /**
     * @param object $xpdo
     * @param array<int,array{subscriber_id:int,user_id:int,username:string}> $rows
     * @return string[]
     */
    protected static function promoteGuestRows($xpdo, array $rows)
    {
        $errors = array();
        foreach ($rows as $row) {
            /** @var sxSubscriber $subscriber */
            $subscriber = $xpdo->getObject('sxSubscriber', (int) $row['subscriber_id']);
            if (!$subscriber) {
                $errors[] = $row['username'] . ': ' . $xpdo->lexicon('sendex_subscriber_err_save');
                continue;
            }

            $subscriber->set('user_id', (int) $row['user_id']);
            if (!$subscriber->save()) {
                $errors[] = $row['username'] . ': ' . $xpdo->lexicon('sendex_subscriber_err_save');
            }
        }

        return $errors;
    }

    /**
     * @param object $xpdo
     * @param int $newsletterId
     * @param array<int,array{user_id:int,username:string,email:string}> $rows
     * @return array{inserted:int,errors:string[]}
     */
    protected static function bulkInsert($xpdo, $newsletterId, array $rows)
    {
        if ($rows === array()) {
            return array('inserted' => 0, 'errors' => array());
        }

        $table = $xpdo->getTableName('sxSubscriber');
        $errors = array();
        $inserted = 0;

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            $placeholders = array();
            $values = array();

            foreach ($chunk as $row) {
                $placeholders[] = '(?, ?, ?, ?)';
                $values[] = (int) $newsletterId;
                $values[] = (int) $row['user_id'];
                $values[] = $row['email'];
                $values[] = sxSubscriberCode::generate(
                    $row['user_id'],
                    $newsletterId,
                    $row['email']
                );
            }

            $sql = 'INSERT INTO ' . $table
                . ' (`newsletter_id`, `user_id`, `email`, `code`) VALUES '
                . implode(', ', $placeholders);

            $stmt = $xpdo->prepare($sql);
            if (!$stmt || !$stmt->execute($values)) {
                foreach ($chunk as $row) {
                    $errors[] = $row['username'] . ': ' . $xpdo->lexicon('sendex_subscriber_err_save');
                }
                continue;
            }
            $inserted += (int) $stmt->rowCount();
        }

        return array('inserted' => $inserted, 'errors' => $errors);
    }
}
