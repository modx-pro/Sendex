<?php

require_once dirname(__FILE__) . '/sxnewsletterbulksubscribe.class.php';

/**
 * Bulk subscribe active group members to a newsletter (#70).
 * Mgr sync path: no per-row sxOn*Subscribe events (#44).
 */
class sxNewsletterGroupSubscribe
{
    /**
     * @param sxNewsletter $newsletter
     * @param int $groupId
     * @return true|string[] true on success, or "username: message" errors
     */
    public static function subscribeGroup(sxNewsletter $newsletter, $groupId)
    {
        $xpdo = $newsletter->xpdo;
        $groupId = (int) $groupId;

        $members = static::fetchGroupMembers($xpdo, $groupId);
        if ($members === array()) {
            return true;
        }

        $result = sxNewsletterBulkSubscribe::subscribeMembers($newsletter, $members);

        return $result['errors'] === array() ? true : $result['errors'];
    }

    /**
     * @param object $xpdo
     * @param int $groupId
     * @return array<int,array{user_id:int,username:string,email:string}>
     */
    public static function fetchGroupMembers($xpdo, $groupId)
    {
        $groupId = (int) $groupId;
        if ($groupId <= 0) {
            return array();
        }

        $c = $xpdo->newQuery('modUser');
        $c->select($xpdo->getSelectColumns('modUser', 'modUser', '', array('id', 'username')));
        $c->select($xpdo->getSelectColumns('modUserProfile', 'Profile', 'profile_', array('email')));
        $c->innerJoin('modUserGroupMember', 'UserGroupMembers');
        $c->innerJoin(
            'modUserGroup',
            'UserGroup',
            '`UserGroupMembers`.`user_group` = `UserGroup`.`id`'
                . ' AND `UserGroup`.`id` = ' . $groupId
        );
        $c->innerJoin(
            'modUserProfile',
            'Profile',
            '`Profile`.`internalKey` = `modUser`.`id`'
        );
        $c->where(array(
            'modUser.active'  => true,
            'Profile.blocked' => false,
        ));

        $members = array();
        if ($c->prepare() && $c->stmt->execute()) {
            while ($row = $c->stmt->fetch(PDO::FETCH_ASSOC)) {
                $members[] = array(
                    'user_id'  => (int) $row['id'],
                    'username' => (string) $row['username'],
                    'email'    => (string) $row['profile_email'],
                );
            }
        }

        return $members;
    }
}
