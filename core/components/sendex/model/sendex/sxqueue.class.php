<?php

require_once dirname(__FILE__) . '/sxqueuesender.class.php';

class sxQueue extends xPDOSimpleObject
{
    /** {inheritDoc} */
    public function save($cacheFlag = null)
    {
        if ($this->get('email_to') == '') {
            return false;
        }

        $hash = $this->computeHash();

        // If a row with this hash already exists, skip insertion (dedup).
        // Return true to signal "already present" so callers can distinguish
        // from an actual save failure.
        if ($this->isNew() && $this->xpdo->getCount('sxQueue', array('hash' => $hash))) {
            return true;
        }

        $this->set('hash', $hash);

        return parent::save($cacheFlag);
    }

    /**
     * Compute deduplication hash.
     * Always unique by (newsletter_id, subscriber_id) so that re-queuing
     * after header/subject changes does not create duplicate pending rows.
     *
     * @return string
     */
    protected function computeHash()
    {
        $fields = array(
            'subscriber_id' => $this->subscriber_id,
            'newsletter_id' => $this->newsletter_id,
        );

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
