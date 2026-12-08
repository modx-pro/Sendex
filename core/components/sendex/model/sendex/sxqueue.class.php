<?php

require_once dirname(__FILE__) . '/sxqueuesender.class.php';

class sxQueue extends xPDOSimpleObject
{
    /**
     * Set by callers that already preloaded duplicates for a batch (#179).
     *
     * @var bool
     */
    public $skipDuplicateCheck = false;

    /** {inheritDoc} */
    public function save($cacheFlag = null)
    {
        if ($this->get('email_to') == '') {
            return false;
        }

        $hash = $this->computeHash();

        // Skip insert when a pending duplicate already exists (dedup).
        // Return true so callers can distinguish "already present" from save failure.
        if (!$this->skipDuplicateCheck && $this->isNew() && $this->hasPendingDuplicate($hash)) {
            return true;
        }

        $this->set('hash', $hash);

        return parent::save($cacheFlag);
    }

    /**
     * Whether a pending row already covers this recipient for the newsletter.
     *
     * Checks the current hash and also identity fields so rows created before
     * the #160 hash change (full header hash) still block re-queue duplicates.
     *
     * @param string $hash
     * @return bool
     */
    protected function hasPendingDuplicate($hash)
    {
        if ($this->xpdo->getCount('sxQueue', array('hash' => $hash))) {
            return true;
        }

        $criteria = array(
            'newsletter_id' => (int) $this->get('newsletter_id'),
            'subscriber_id' => (int) $this->get('subscriber_id'),
        );
        // Guest/legacy rows with subscriber_id=0 must not collide across emails.
        if ((int) $this->get('subscriber_id') <= 0) {
            $criteria['email_to'] = (string) $this->get('email_to');
        }

        return (bool) $this->xpdo->getCount('sxQueue', $criteria);
    }

    /**
     * Compute deduplication hash.
     * Unique by (newsletter_id, subscriber_id); for subscriber_id=0 also email_to
     * so re-queuing after header/subject changes does not create duplicate pending rows.
     *
     * @return string
     */
    protected function computeHash()
    {
        $subscriberId = (int) $this->get('subscriber_id');
        $fields = array(
            'subscriber_id' => $subscriberId,
            'newsletter_id' => (int) $this->get('newsletter_id'),
        );
        if ($subscriberId <= 0) {
            $fields['email_to'] = (string) $this->get('email_to');
        }

        return sha1(serialize($fields));
    }


    /**
     * Send queue email (delegates to sxQueueSender; compact body rendered at send #64).
     *
     * @return true|false|string
     */
    public function send()
    {
        return sxQueueSender::sendOne($this);
    }
}
