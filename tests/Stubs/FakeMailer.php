<?php

class FakeMailer
{
    /** @var string */
    public $ErrorInfo = 'SMTP down';

    /** @var array<string,string> */
    public $headers = array();

    /**
     * @param string $name
     * @param string $value
     */
    public function addCustomHeader($name, $value)
    {
        $this->headers[$name] = $value;
    }
}
