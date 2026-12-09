<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscribercsv.class.php';

class SubscriberCsvTest extends TestCase
{
    public function testResolveFieldsKeepsOnlyAllowed(): void
    {
        $fields = sxSubscriberCsv::resolveFields('email, username, hack, phone');
        $this->assertSame(array('email', 'username', 'phone'), $fields);
    }

    public function testResolveFieldsEmptyWhenNoneValid(): void
    {
        $this->assertSame(array(), sxSubscriberCsv::resolveFields('foo,bar'));
    }

    public function testJoinFlags(): void
    {
        $this->assertTrue(sxSubscriberCsv::needsUserJoin(array('username')));
        $this->assertFalse(sxSubscriberCsv::needsUserJoin(array('email')));
        $this->assertTrue(sxSubscriberCsv::needsProfileJoin(array('email', 'phone')));
        $this->assertFalse(sxSubscriberCsv::needsProfileJoin(array('email')));
    }

    public function testSelectColumns(): void
    {
        $columns = sxSubscriberCsv::selectColumns(array('email', 'username', 'fullname'));
        $this->assertSame(
            array('sxSubscriber.email', 'User.username', 'Profile.fullname'),
            $columns
        );
    }

    public function testEncodeStartsWithBomAndHeader(): void
    {
        $csv = sxSubscriberCsv::encode(
            array(array('email' => 'a@example.com', 'phone' => '+79001234567')),
            array('email', 'phone')
        );

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringStartsWith("\xEF\xBB\xBFemail,phone\n", $csv);
        $this->assertStringEndsWith("a@example.com,+79001234567\n", $csv);
    }

    public function testEncodeDerivesHeaderFromFirstRowWhenFieldsOmitted(): void
    {
        $csv = sxSubscriberCsv::encode(array(
            array('email' => 'a@example.com', 'name' => 'Ann'),
        ));

        $this->assertStringStartsWith("\xEF\xBB\xBFemail,name\n", $csv);
    }

    public function testEncodeKeepsHeaderWhenThereAreNoRows(): void
    {
        $this->assertSame("\xEF\xBB\xBFemail,phone\n", sxSubscriberCsv::encode(array(), array('email', 'phone')));
    }

    public function testEncodeRowsHasNoBomOrHeader(): void
    {
        $csv = sxSubscriberCsv::encodeRows(array(
            array('email' => 'b@example.com', 'name' => 'Bob'),
        ));

        $this->assertSame("b@example.com,Bob\n", $csv);
    }

    public function testEncodeCsv(): void
    {
        $csv = sxSubscriberCsv::encode(array(
            array('email' => 'a@example.com', 'name' => 'Ann'),
            array('email' => 'b@example.com', 'name' => "Be,e"),
        ));
        $this->assertStringContainsString('a@example.com', $csv);
        $this->assertStringContainsString('b@example.com', $csv);
        $this->assertStringContainsString('"Be,e"', $csv);
    }

    public function testPhoneNumbersKeepLeadingPlus(): void
    {
        $this->assertSame('+79001234567', sxSubscriberCsv::neutralizeCsvCell('+79001234567'));
        $this->assertSame('+7 (900) 123-45-67', sxSubscriberCsv::neutralizeCsvCell('+7 (900) 123-45-67'));
        // Not a phone: still protected as a formula.
        $this->assertSame("'+1234abc", sxSubscriberCsv::neutralizeCsvCell('+1234abc'));
    }

    public function testEncodeNeutralizesFormulaCells(): void
    {
        $this->assertSame("'=1+1", sxSubscriberCsv::neutralizeCsvCell('=1+1'));
        $this->assertSame("'@SUM(A1)", sxSubscriberCsv::neutralizeCsvCell('@SUM(A1)'));
        $this->assertSame("'\t=1+1", sxSubscriberCsv::neutralizeCsvCell("\t=1+1"));
        $this->assertSame("'\r=1+1", sxSubscriberCsv::neutralizeCsvCell("\r=1+1"));
        $this->assertSame("'-1+1", sxSubscriberCsv::neutralizeCsvCell('-1+1'));
        $this->assertSame('safe@example.com', sxSubscriberCsv::neutralizeCsvCell('safe@example.com'));

        $csv = sxSubscriberCsv::encode(array(
            array('email' => '=1+1', 'name' => 'Ann'),
        ));
        $this->assertStringContainsString("'=1+1", $csv);
    }

    public function testExportProcessorContract(): void
    {
        $processorFile = dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/newsletter/subscriber/export.class.php';
        $source = file_get_contents($processorFile);
        $this->assertNotFalse($source);
        $this->assertStringContainsString("permission = 'sendex_export'", $source);
        $this->assertStringNotContainsString('subscribers.csv', $source);
        $this->assertStringNotContainsString('assets_url', $source);
        $this->assertStringNotContainsString('fopen(', $source);
    }

    public function testExportProcessorStreamsRowsInBoundedChunks(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/newsletter/subscriber/export.class.php'
        );
        $this->assertNotFalse($source);

        $this->assertStringNotContainsString('fetchAll', $source);
        $this->assertStringContainsString('fetch(PDO::FETCH_ASSOC)', $source);
        $this->assertStringContainsString('limit($limit, $offset)', $source);
        $this->assertStringContainsString('sortby(', $source);
        $this->assertStringContainsString("'offset'", $source);
        $this->assertStringContainsString("'done'", $source);
        $this->assertStringContainsString('sxSubscriberCsv::encodeRows', $source);
    }

    public function testExportProcessorReturnsBoundedChunks(): void
    {
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/newsletter/subscriber/export.class.php';

        $modx = new FakeModX();
        $modx->queryRows = array(
            array('email' => 'a@example.com'),
            array('email' => 'b@example.com'),
            array('email' => 'c@example.com'),
        );

        $processor = new sxSubscribersExportProcessor($modx, array(
            'newsletter_id' => 5,
            'limit'         => 2,
        ));
        $response = $processor->process();
        $this->assertTrue($response['success']);
        $this->assertSame(
            "\xEF\xBB\xBFemail\na@example.com\nb@example.com\n",
            $response['object']['csv']
        );
        $this->assertSame(2, $response['object']['offset']);
        $this->assertFalse($response['object']['done']);

        $processor = new sxSubscribersExportProcessor($modx, array(
            'newsletter_id' => 5,
            'limit'         => 2,
            'offset'        => 2,
        ));
        $response = $processor->process();
        $this->assertSame("c@example.com\n", $response['object']['csv']);
        $this->assertSame(3, $response['object']['offset']);
        $this->assertTrue($response['object']['done']);
    }

    public function testManagerDownloadAddsBomAndLoopsChunks(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );
        $this->assertNotFalse($source);

        $this->assertStringContainsString('exportSubscriberChunk', $source);
        $this->assertStringContainsString('payload.done', $source);
        $this->assertStringContainsString('\uFEFF', $source);
        $this->assertStringContainsString('charCodeAt(0) !== 0xFEFF', $source);
        $this->assertStringContainsString('new Blob(parts', $source);
    }
}
