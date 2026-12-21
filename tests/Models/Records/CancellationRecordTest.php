<?php
namespace josemmo\Verifactu\Tests\Models\Records;

use DateTimeImmutable;
use josemmo\Verifactu\Exceptions\InvalidModelException;
use josemmo\Verifactu\Models\ComputerSystem;
use josemmo\Verifactu\Models\Records\CancellationRecord;
use josemmo\Verifactu\Models\Records\InvoiceIdentifier;
use josemmo\Verifactu\Models\Records\Record;
use josemmo\Verifactu\Tests\TestUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UXML\UXML;

final class CancellationRecordTest extends TestCase {
    /**
     * @return array<string,string[]> PHPUnit provider
     */
    public static function xmlPathsProvider(): array {
        return [
            'simple' => [__DIR__ . '/cancellation-record.xml'],
        ];
    }

    public function testRequiresPreviousInvoice(): void {
        $record = new CancellationRecord();
        $record->invoiceId = new InvoiceIdentifier();
        $record->invoiceId->issuerId = '89890001K';
        $record->invoiceId->invoiceNumber = '12345679/G34';
        $record->invoiceId->issueDate = new DateTimeImmutable('2024-01-01');
        $record->previousInvoiceId = null; // This is not allowed
        $record->previousHash = null; // This is not allowed
        $record->hashedAt = new DateTimeImmutable('2024-01-01T19:20:40+01:00');
        $record->hash = $record->calculateHash();
        try {
            $record->validate();
            $this->fail('Did not throw exception for missing previous invoice');
        } catch (InvalidModelException $e) {
            $this->assertStringContainsString('Previous invoice ID is required', $e->getMessage());
            $this->assertStringContainsString('Previous hash is required', $e->getMessage());
        }

        $record->previousInvoiceId = new InvoiceIdentifier();
        $record->previousInvoiceId->issuerId = '89890001K';
        $record->previousInvoiceId->invoiceNumber = '12345679/G34';
        $record->previousInvoiceId->issueDate = new DateTimeImmutable('2024-01-01');
        $record->hash = $record->calculateHash();
        try {
            $record->validate();
            $this->fail('Did not throw exception for missing previous hash');
        } catch (InvalidModelException $e) {
            $this->assertStringContainsString('Previous hash is required', $e->getMessage());
        }
    }

    public function testCalculatesHashForOtherRecords(): void {
        $record = new CancellationRecord();
        $record->invoiceId = new InvoiceIdentifier();
        $record->invoiceId->issuerId = '89890001K';
        $record->invoiceId->invoiceNumber = '12345679/G34';
        $record->invoiceId->issueDate = new DateTimeImmutable('2024-01-01');
        $record->previousInvoiceId = new InvoiceIdentifier();
        $record->previousInvoiceId->issuerId = '89890001K';
        $record->previousInvoiceId->invoiceNumber = '12345679/G34';
        $record->previousInvoiceId->issueDate = new DateTimeImmutable('2024-01-01');
        $record->previousHash = 'F7B94CFD8924EDFF273501B01EE5153E4CE8F259766F88CF6ACB8935802A2B97';
        $record->hashedAt = new DateTimeImmutable('2024-01-01T19:20:40+01:00');
        $record->hash = $record->calculateHash();
        $this->assertEquals('177547C0D57AC74748561D054A9CEC14B4C4EA23D1BEFD6F2E69E3A388F90C68', $record->hash);
        $record->validate();
    }

    #[DataProvider('xmlPathsProvider')]
    public function testImportsAndExportsXmlElement(string $xmlPath): void {
        // Import model
        $modelXml = TestUtils::getXmlFile($xmlPath);
        $record = Record::fromXml($modelXml);
        $this->assertInstanceOf(CancellationRecord::class, $record);
        $record->validate();

        // Import computer system
        $computerSystemXml = $modelXml->get('sum1:SistemaInformatico');
        $this->assertNotNull($computerSystemXml);
        $computerSystem = ComputerSystem::fromXml($computerSystemXml);

        // Export model
        $exportedXml = UXML::newInstance('container', null, ['xmlns:sum1' => Record::NS]);
        $record->export($exportedXml, $computerSystem);
        $this->assertXmlStringEqualsXmlString($modelXml, $exportedXml->get('sum1:RegistroAnulacion')?->asXML() ?? '');
    }

    public function testKeepsImportedDateText(): void {
        // Formats accepted by the AEAT, which hashes the date as the text in the XML
        $hashes = [];
        foreach (['2024-01-01T19:20:40+01:00', '2024-01-01T18:20:40Z', '2024-01-01T18:20:40-00:00', '2024-01-01T19:20:40+01'] as $hashedAt) {
            // Build XML from another system
            $modelXml = TestUtils::getXmlFile(__DIR__ . '/cancellation-record.xml');
            $payload = 'IDEmisorFacturaAnulada=' . $modelXml->get('sum1:IDFactura/sum1:IDEmisorFacturaAnulada')?->asText()
                . '&NumSerieFacturaAnulada=' . $modelXml->get('sum1:IDFactura/sum1:NumSerieFacturaAnulada')?->asText()
                . '&FechaExpedicionFacturaAnulada=' . $modelXml->get('sum1:IDFactura/sum1:FechaExpedicionFacturaAnulada')?->asText()
                . '&Huella=' . $modelXml->get('sum1:Encadenamiento/sum1:RegistroAnterior/sum1:Huella')?->asText()
                . '&FechaHoraHusoGenRegistro=' . $hashedAt;
            $hash = strtoupper(hash('sha256', $payload));
            $hashedAtElement = $modelXml->get('sum1:FechaHoraHusoGenRegistro');
            $hashElement = $modelXml->get('sum1:Huella');
            $computerSystemXml = $modelXml->get('sum1:SistemaInformatico');
            $this->assertNotNull($hashedAtElement);
            $this->assertNotNull($hashElement);
            $this->assertNotNull($computerSystemXml);
            $hashedAtElement->element()->textContent = $hashedAt;
            $hashElement->element()->textContent = $hash;

            // Import, validate and export
            $record = Record::fromXml($modelXml);
            $record->validate();
            $exportedXml = UXML::newInstance('container', null, ['xmlns:sum1' => Record::NS]);
            $record->export($exportedXml, ComputerSystem::fromXml($computerSystemXml));
            $this->assertEquals($hashedAt, $exportedXml->get('sum1:RegistroAnulacion/sum1:FechaHoraHusoGenRegistro')?->asText());
            $this->assertEquals($hash, $exportedXml->get('sum1:RegistroAnulacion/sum1:Huella')?->asText());
            $hashes[] = $hash;

            // A new date is written as "±hh:mm"
            $record->hashedAt = new DateTimeImmutable($hashedAt);
            $exportedXml = UXML::newInstance('container', null, ['xmlns:sum1' => Record::NS]);
            $record->export($exportedXml, ComputerSystem::fromXml($computerSystemXml));
            $this->assertEquals(
                $record->hashedAt->format('c'),
                $exportedXml->get('sum1:RegistroAnulacion/sum1:FechaHoraHusoGenRegistro')?->asText()
            );
        }
        $this->assertCount(4, array_unique($hashes));
    }

    public function testFormatsNewDatesWithOffset(): void {
        $record = new CancellationRecord();
        $record->invoiceId = new InvoiceIdentifier('89890001K', '12345679/G34', new DateTimeImmutable('2024-01-01'));
        $record->previousHash = 'F7B94CFD8924EDFF273501B01EE5153E4CE8F259766F88CF6ACB8935802A2B97';
        $record->hashedAt = new DateTimeImmutable('2024-01-01T18:20:40Z');
        $withZulu = $record->calculateHash();
        $record->hashedAt = new DateTimeImmutable('2024-01-01T18:20:40+00:00');
        $this->assertEquals($record->calculateHash(), $withZulu);
    }
}
