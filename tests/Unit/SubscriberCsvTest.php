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
        $this->assertStringEndsWith("a@example.com,\"\t+79001234567\"\n", $csv);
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

    public function testPhoneNumbersKeepLeadingPlusAsExcelText(): void
    {
        // A leading tab makes Excel treat the cell as text instead of a formula (#241).
        $this->assertSame("\t+79001234567", sxSubscriberCsv::neutralizeCsvCell('+79001234567'));
        $this->assertSame("\t+7 (900) 123-45-67", sxSubscriberCsv::neutralizeCsvCell('+7 (900) 123-45-67'));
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
    }

    public function testEncodeNeutralizesFormulasBehindLeadingWhitespace(): void
    {
        // Importers trim leading whitespace before formula detection, so a
        // space/LF/VT/FF prefix must not smuggle the formula through (#281).
        $this->assertSame("' =1+1", sxSubscriberCsv::neutralizeCsvCell(' =1+1'));
        $this->assertSame("'\n=1+1", sxSubscriberCsv::neutralizeCsvCell("\n=1+1"));
        $this->assertSame("'\x0b=1+1", sxSubscriberCsv::neutralizeCsvCell("\x0b=1+1"));
        $this->assertSame("'\x0c=1+1", sxSubscriberCsv::neutralizeCsvCell("\x0c=1+1"));
        $this->assertSame("' @SUM(A1)", sxSubscriberCsv::neutralizeCsvCell(' @SUM(A1)'));
        // A padded phone number is still a phone: Excel text cell (#281).
        // The tab prefixes the trimmed value so trimming importers cannot
        // re-expose the leading plus either.
        $this->assertSame("\t+79001234567", sxSubscriberCsv::neutralizeCsvCell(' +79001234567'));
        // Plain leading whitespace on safe values is left untouched.
        $this->assertSame(' Ann', sxSubscriberCsv::neutralizeCsvCell(' Ann'));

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
        $this->assertStringContainsString('$q->limit($limit);', $source);
        $this->assertStringContainsString('sortby(', $source);
        $this->assertStringContainsString("'last_id'", $source);
        $this->assertStringContainsString('id:>', $source);
        $this->assertStringContainsString("'done'", $source);
        $this->assertStringContainsString('sxSubscriberCsv::encodeRows', $source);
    }

    public function testExportProcessorReturnsBoundedChunksWithKeysetCursor(): void
    {
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/newsletter/subscriber/export.class.php';

        $modx = new FakeModX();
        // Seeded out of order with a foreign-newsletter row: FakeQuery now
        // evaluates where/sortby like the DB (#284), so the processor must
        // filter by newsletter, sort by id and page by keyset cursor.
        $modx->queryRows = array(
            array('id' => 2, 'newsletter_id' => 5, 'email' => 'b@example.com', '_cursor_id' => 2),
            array('id' => 99, 'newsletter_id' => 6, 'email' => 'x@example.com', '_cursor_id' => 99),
            array('id' => 1, 'newsletter_id' => 5, 'email' => 'a@example.com', '_cursor_id' => 1),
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
        $this->assertSame(2, $response['object']['last_id']);
        $this->assertFalse($response['object']['done']);

        $modx->queryRows = array(
            array('id' => 3, 'newsletter_id' => 5, 'email' => 'c@example.com', '_cursor_id' => 3),
        );
        $processor = new sxSubscribersExportProcessor($modx, array(
            'newsletter_id' => 5,
            'limit'         => 2,
            'last_id'       => 2,
        ));
        $response = $processor->process();
        $this->assertSame("c@example.com\n", $response['object']['csv']);
        $this->assertSame(3, $response['object']['last_id']);
        $this->assertTrue($response['object']['done']);

        // The second request pages by id, not by a shifting OFFSET.
        $this->assertSame(2, $modx->lastQuery->where['sxSubscriber.id:>']);
        $this->assertSame(5, $modx->lastQuery->where['sxSubscriber.newsletter_id']);
        $this->assertSame(0, $modx->lastQuery->offset);
    }

    public function testManagerDownloadAddsBomAndLoopsChunks(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );
        $this->assertNotFalse($source);

        $this->assertStringContainsString('exportSubscriberChunk', $source);
        $this->assertStringContainsString('payload.done', $source);
        $this->assertStringContainsString('payload.last_id', $source);
        $this->assertStringContainsString('\uFEFF', $source);
        $this->assertStringContainsString('charCodeAt(0) !== 0xFEFF', $source);
        $this->assertStringContainsString('new Blob(parts', $source);
    }

    public function testManagerWritesExportChunksIncrementallyWhenSupported(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );
        $this->assertNotFalse($source);

        // File System Access API: each chunk is written to disk, not kept in memory.
        $this->assertStringContainsString('showSaveFilePicker', $source);
        $this->assertStringContainsString('createWritable', $source);
        $this->assertStringContainsString('writable.write(payload.csv)', $source);
        $this->assertStringContainsString('writable.close()', $source);
        $this->assertStringContainsString('abortSubscriberExport', $source);
        // Browsers without the API still fall back to the Blob download.
        $this->assertStringContainsString('saveCsvFile', $source);
    }
}
