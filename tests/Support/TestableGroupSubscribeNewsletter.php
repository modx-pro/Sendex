<?php

require_once __DIR__ . '/TestableNewsletter.php';
require_once __DIR__ . '/TestableGroupSubscribe.php';

/**
 * Newsletter stub whose group subscribe runs against injected members.
 */
class TestableGroupSubscribeNewsletter extends TestableNewsletter
{
    /** @var array<int,array{user_id:int,username:string,email:string}> */
    public $members = array();

    /**
     * @param int $group_id
     * @return true|string[]
     */
    public function subscribeGroup($group_id = 0)
    {
        TestableGroupSubscribe::$fixtureMembers = $this->members;

        return TestableGroupSubscribe::subscribeGroup($this, $group_id);
    }
}
