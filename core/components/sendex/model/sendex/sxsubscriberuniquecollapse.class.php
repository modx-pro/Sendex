<?php

/**
 * Plan collapse of duplicate (newsletter_id, email) subscriber rows (#167).
 *
 * Keep user_id > 0 (MIN id among those); otherwise MIN(id). Remap losers → keeper.
 */
class sxSubscriberUniqueCollapse
{
    /**
     * @param array $rows Each row: id, newsletter_id, user_id, email (keys as string or int)
     * @return array{keep: int[], delete: int[], remap: array<int,int>}
     */
    public static function plan(array $rows)
    {
        $groups = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $email = self::normalizeEmail(isset($row['email']) ? $row['email'] : null);
            if ($email === '') {
                continue;
            }
            $newsletterId = (int) (isset($row['newsletter_id']) ? $row['newsletter_id'] : 0);
            $id = (int) (isset($row['id']) ? $row['id'] : 0);
            if ($id <= 0) {
                continue;
            }
            $key = $newsletterId . "\0" . $email;
            if (!isset($groups[$key])) {
                $groups[$key] = array();
            }
            $groups[$key][] = array(
                'id'      => $id,
                'user_id' => (int) (isset($row['user_id']) ? $row['user_id'] : 0),
            );
        }

        $keep = array();
        $delete = array();
        $remap = array();

        foreach ($groups as $members) {
            if (count($members) < 2) {
                if (isset($members[0])) {
                    $keep[] = $members[0]['id'];
                }
                continue;
            }

            $keepId = self::chooseKeepId($members);
            $keep[] = $keepId;
            foreach ($members as $member) {
                $loserId = $member['id'];
                if ($loserId === $keepId) {
                    continue;
                }
                $delete[] = $loserId;
                $remap[$loserId] = $keepId;
            }
        }

        return array(
            'keep'   => $keep,
            'delete' => $delete,
            'remap'  => $remap,
        );
    }

    /**
     * @param array $members Each: id, user_id
     * @return int
     */
    public static function chooseKeepId(array $members)
    {
        $withUser = array();
        foreach ($members as $member) {
            if ((int) $member['user_id'] > 0) {
                $withUser[] = (int) $member['id'];
            }
        }
        $candidates = $withUser !== array() ? $withUser : array_map(
            function ($member) {
                return (int) $member['id'];
            },
            $members
        );
        if ($candidates === array()) {
            return 0;
        }

        return (int) min($candidates);
    }

    /**
     * @param mixed $email
     * @return string
     */
    public static function normalizeEmail($email)
    {
        if ($email === null) {
            return '';
        }

        return strtolower(trim((string) $email));
    }
}
