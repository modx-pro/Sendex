<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2)
    . '/core/components/sendex/model/sendex/sxunsubscriberequest.class.php';

class UnsubscribeRequestTest extends TestCase
{
    /**
     * @param array $overrides
     * @return array
     */
    private function request(array $overrides = array())
    {
        return array_merge(array(
            'sx_action' => 'unsubscribe',
            'code'      => 'abc123',
        ), $overrides);
    }

    public function testRequestWithoutCodeIsNotUnsubscribe()
    {
        $this->assertFalse(sxUnsubscribeRequest::hasCode(array('sx_action' => 'unsubscribe')));
        $this->assertSame(
            sxUnsubscribeRequest::MODE_NONE,
            sxUnsubscribeRequest::mode(array('sx_action' => 'unsubscribe'), array('REQUEST_METHOD' => 'GET'))
        );
    }

    public function testOtherActionsAreNotUnsubscribe()
    {
        $this->assertSame(
            sxUnsubscribeRequest::MODE_NONE,
            sxUnsubscribeRequest::mode(
                array('sx_action' => 'subscribe', 'code' => 'abc123'),
                array('REQUEST_METHOD' => 'POST')
            )
        );
    }

    public function testGetShowsConfirmationByDefault()
    {
        $this->assertSame(
            sxUnsubscribeRequest::MODE_CONFIRM,
            sxUnsubscribeRequest::mode($this->request(), array('REQUEST_METHOD' => 'GET'), true)
        );
    }

    public function testGetExecutesWhenConfirmationDisabled()
    {
        $this->assertSame(
            sxUnsubscribeRequest::MODE_EXECUTE,
            sxUnsubscribeRequest::mode($this->request(), array('REQUEST_METHOD' => 'GET'), false)
        );
    }

    public function testFormPostExecutes()
    {
        $this->assertSame(
            sxUnsubscribeRequest::MODE_EXECUTE,
            sxUnsubscribeRequest::mode($this->request(), array('REQUEST_METHOD' => 'POST'), true)
        );
    }

    public function testOneClickPostIsDetected()
    {
        $request = $this->request(array('List-Unsubscribe' => 'One-Click'));

        $this->assertSame(
            sxUnsubscribeRequest::MODE_ONE_CLICK,
            sxUnsubscribeRequest::mode($request, array('REQUEST_METHOD' => 'POST'), true)
        );
        $this->assertSame(
            sxUnsubscribeRequest::MODE_ONE_CLICK,
            sxUnsubscribeRequest::mode($request, array('REQUEST_METHOD' => 'POST'), false)
        );
    }

    public function testOneClickRequiresPost()
    {
        $request = $this->request(array('List-Unsubscribe' => 'One-Click'));

        $this->assertFalse(sxUnsubscribeRequest::isOneClick($request, 'GET'));
        $this->assertSame(
            sxUnsubscribeRequest::MODE_CONFIRM,
            sxUnsubscribeRequest::mode($request, array('REQUEST_METHOD' => 'GET'), true)
        );
    }

    public function testOneClickValueIsTrimmedAndCaseInsensitive()
    {
        $this->assertTrue(
            sxUnsubscribeRequest::isOneClick(array('List-Unsubscribe' => ' one-click '), 'POST')
        );
    }

    public function testOneClickIgnoresNonStringValue()
    {
        $this->assertFalse(
            sxUnsubscribeRequest::isOneClick(array('List-Unsubscribe' => array('One-Click')), 'POST')
        );
    }

    public function testMethodDefaultsToGetWhenServerHasNoMethod()
    {
        $this->assertSame(
            sxUnsubscribeRequest::MODE_CONFIRM,
            sxUnsubscribeRequest::mode($this->request(), array(), true)
        );
    }
}
