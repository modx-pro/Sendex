<?php

use PHPUnit\Framework\TestCase;

class QueueSendProcessorTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/queue/send.class.php';
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/queue/send_all.class.php';
    }

    public function testSendProcessorRequiresIds()
    {
        $processor = new sxQueueSendProcessor($this->modx, array('ids' => ''));
        $response = $processor->process();

        $this->assertFalse($response['success']);
        $this->assertSame('sendex_queue_err_ns', $response['message']);

        $processor = new sxQueueSendProcessor($this->modx, array('ids' => array()));
        $response = $processor->process();

        $this->assertFalse($response['success']);
        $this->assertSame('sendex_queue_err_ns', $response['message']);
    }

    public function testSendProcessorAcceptsArrayIds()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $processor = new sxQueueSendProcessor($this->modx, array('ids' => array(1, 2)));
        $response = $processor->process();

        $this->assertTrue($response['success']);
        $this->assertFalse($this->hasQueueId(1));
        $this->assertFalse($this->hasQueueId(2));
    }

    public function testSendProcessorFailsOnMailError()
    {
        $this->addQueue(7);
        /** @var FakeMail $mail */
        $mail = $this->modx->getService('mail');
        $mail->sendResult = false;
        $mail->mailer->ErrorInfo = 'SMTP <img src=x onerror=alert(1)> down';

        $processor = new sxQueueSendProcessor($this->modx, array('ids' => '7'));
        $response = $processor->process();

        $this->assertFalse($response['success']);
        $this->assertSame('SMTP &lt;img src=x onerror=alert(1)&gt; down', $response['message']);
    }

    public function testSendAllProcessorFailsOnFirstError()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        /** @var FakeMail $mail */
        $mail = $this->modx->getService('mail');
        $mail->sendResult = false;
        $mail->mailer->ErrorInfo = 'boom <b>first</b>';

        $processor = new sxQueueSendAllProcessor($this->modx);
        $response = $processor->process();

        $this->assertFalse($response['success']);
        $this->assertSame('boom &lt;b&gt;first&lt;/b&gt;', $response['message']);
        $this->assertTrue($this->hasQueueId(2), 'stopOnError must not send the second row');
    }

    public function testSendAllProcessorRespectsQueueLimitAndReportsRemaining()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);
        $this->modx->options['sendex_queue_limit'] = 1;

        $processor = new sxQueueSendAllProcessor($this->modx);
        $response = $processor->process();

        $this->assertTrue($response['success']);
        $this->assertSame(1, $response['object']['sent']);
        // remaining is a boolean "more work" flag since #249 (limit+1 probe, no COUNT).
        $this->assertSame(1, $response['object']['remaining']);
    }

    public function testSendProcessorRespectsLimitAndReportsRemaining()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);
        $this->modx->options['sendex_queue_limit'] = 2;

        $processor = new sxQueueSendProcessor($this->modx, array('ids' => '1,2,3'));
        $response = $processor->process();

        $this->assertTrue($response['success']);
        $this->assertSame(2, $response['object']['sent']);
        $this->assertSame(1, $response['object']['remaining']);
        $this->assertTrue($this->hasQueueId(3), 'rows beyond the batch limit must stay queued');
    }

    public function testProcessorsDelegateToQueueSender()
    {
        $send = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/queue/send.class.php'
        );
        $sendAll = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/queue/send_all.class.php'
        );
        $cron = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/cron/send.php'
        );

        $this->assertStringContainsString('sxQueueSender::flush', $send);
        $this->assertStringContainsString('sxQueueSender::flush', $sendAll);
        $this->assertStringContainsString('sxQueueSender::flush', $cron);
        $this->assertStringNotContainsString('$queue->send()', $send);
        $this->assertStringNotContainsString('$queue->send()', $sendAll);
    }

    /**
     * @param int $id
     */
    private function addQueue($id)
    {
        if ($this->modx->getObject('sxSubscriber', 1) === null) {
            $subscriber = new sxSubscriber($this->modx);
            $subscriber->fromArray(array(
                'id'            => 1,
                'newsletter_id' => 1,
                'user_id'       => 0,
                'email'         => 'user@example.com',
                'code'          => 'alive',
            ));
            $this->modx->subscribers[] = $subscriber;
        }

        $queue = new sxQueue($this->modx);
        $queue->fromArray(array(
            'id'              => $id,
            'newsletter_id'   => 1,
            'subscriber_id'   => 1,
            'email_to'        => 'user' . $id . '@example.com',
            'email_subject'   => 'Hi',
            'email_body'      => 'Body',
            'email_from'      => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'     => 'from@example.com',
        ));
        $this->modx->queues[] = $queue;
    }

    /**
     * @param int $id
     * @return bool
     */
    private function hasQueueId($id)
    {
        foreach ($this->modx->queues as $queue) {
            if ((int) $queue->get('id') === $id) {
                return true;
            }
        }

        return false;
    }
}
