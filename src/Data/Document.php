<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Enums\LabelFormat;

/**
 * Binary document returned by GService: a label (GET /api/Shipment/Label) or a pickup list (GET /api/Shipment/PickupList).
 *
 * content holds the decoded data; the label endpoint returns one entry per
 * requested shipment, in the order of the request.
 */
final readonly class Document
{
    public function __construct(
        public string $content,
        public LabelFormat $format = LabelFormat::Pdf,
        public ?string $shipmentNumber = null,
    ) {}

    public static function fromBase64(mixed $data, LabelFormat $format = LabelFormat::Pdf, ?string $shipmentNumber = null): self
    {
        $decoded = is_string($data) && $data !== '' ? base64_decode($data, true) : false;

        return new self($decoded !== false ? $decoded : '', $format, $shipmentNumber);
    }

    public function base64(): string
    {
        return base64_encode($this->content);
    }

    public function mimeType(): string
    {
        return $this->format->mimeType();
    }

    /**
     * Suggested file name, for example "label-1234567890123.pdf".
     */
    public function filename(string $prefix = 'label'): string
    {
        $suffix = $this->shipmentNumber !== null ? '-' . preg_replace('/[^A-Za-z0-9_-]/', '', $this->shipmentNumber) : '';

        return $prefix . $suffix . '.' . $this->format->extension();
    }
}
