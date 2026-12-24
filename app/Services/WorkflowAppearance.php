<?php

/** Native XPDL typography and editor appearance that XPDL cannot express. */
final class WorkflowAppearance
{
    private const EXTENSION = 'seSendok.WorkflowAppearance';
    private const NATIVE = [
        'fontFamily' => 'FontName', 'fontSize' => 'SizeFont', 'textAlign' => 'Alignment',
        'textColor' => 'ColorFont', 'bold' => 'Bold', 'italic' => 'Italic',
        'underline' => 'Underline', 'strike' => 'Strikeout',
    ];
    private const ENUMS = [
        'textAlign' => ['left', 'center', 'right'],
        'verticalAlign' => ['top', 'middle', 'bottom'],
        'fillMode' => ['solid', 'none', 'gradient'],
        'linePattern' => ['auto', 'solid', 'dash', 'dot', 'dashdot', 'none'],
        'routing' => ['imported', 'straight', 'orthogonal', 'rounded', 'curved'],
        'listStyle' => ['none', 'bullets', 'dashes', 'numbers', 'letters'],
        'shadow' => ['none', 'soft', 'raised'],
        'arrowFill' => ['auto', 'transparent', 'solid'],
        'arrowOutline' => ['auto', 'solid', 'dash', 'dot', 'none'],
        'arrowEnds' => ['auto', 'none', 'end', 'start', 'both'],
        'arrowPosition' => ['auto', 'center', 'edge', 'corner', 'custom'],
        'arrowSide' => ['top', 'right', 'bottom', 'left'],
        'arrowShape' => ['auto', 'triangle', 'open', 'stealth', 'diamond', 'circle', 'hexagon', 'square'],
    ];
    private const NUMBERS = [
        'fontSize' => [6, 72], 'lineSpacing' => [1, 2.5], 'strokeWidth' => [0.5, 12],
        'opacity' => [0, 100], 'cornerRadius' => [0, 48], 'gradientAngle' => [0, 360],
        'arrowSize' => [5, 28], 'arrowOutlineWidth' => [0.5, 8], 'arrowFraction' => [0, 100],
        'labelOffset' => [-80, 80],
    ];
    private const COLORS = ['textColor', 'gradientColor', 'arrowColor', 'outlineColor'];
    private const FLAGS = ['bold', 'italic', 'underline', 'strike', 'wrapText', 'autoContrast', 'lineJumps'];

    private static function child(?DOMElement $parent, string $name): ?DOMElement
    {
        foreach ($parent?->childNodes ?? [] as $element) {
            if ($element instanceof DOMElement && $element->localName === $name) return $element;
        }
        return null;
    }

    private static function extension(DOMElement $item): ?DOMElement
    {
        foreach (self::child($item, 'ExtendedAttributes')?->childNodes ?? [] as $element) {
            if ($element instanceof DOMElement && $element->getAttribute('Name') === self::EXTENSION) return $element;
        }
        return null;
    }

    private static function value(string $key, mixed $value): mixed
    {
        if (isset(self::ENUMS[$key])) return in_array($value, self::ENUMS[$key], true) ? $value : null;
        if (isset(self::NUMBERS[$key])) {
            [$minimum, $maximum] = self::NUMBERS[$key];
            return is_numeric($value) && (float)$value >= $minimum && (float)$value <= $maximum ? round((float)$value, 2) : null;
        }
        if (in_array($key, self::FLAGS, true)) return is_bool($value) ? $value : null;
        if (in_array($key, self::COLORS, true)) {
            return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? strtolower($value) : null;
        }
        if ($key === 'fontFamily' && is_string($value) && preg_match('/^[\pL\pN ._-]{1,60}$/uD', $value)) return $value;
        return null;
    }

    public static function read(DOMElement $item, ?DOMElement $graphics): array
    {
        $appearance = [];
        $formatting = self::child($graphics, 'Formatting');
        foreach (self::NATIVE as $key => $name) {
            $value = self::child($formatting, $name)?->textContent;
            if ($value === null || $value === '') continue;
            $value = match ($key) {
                'textColor' => preg_match('/^-?\d{1,11}$/D', $value) ? sprintf('#%06x', (int)$value & 0xffffff) : null,
                'textAlign' => strtolower($value),
                'bold', 'italic', 'underline', 'strike' => in_array(strtolower($value), ['true', '1'], true),
                default => $value,
            };
            $valid = self::value($key, $value);
            if ($valid !== null) $appearance[$key] = $valid;
        }
        $argb = $graphics?->getAttribute('FillColor');
        if (is_string($argb) && preg_match('/^\d{1,11}$/D', $argb) && ((int)$argb >> 24) === 0) {
            $appearance['fillMode'] = 'none';
        }
        $value = self::extension($item)?->getAttribute('Value') ?? '';
        $custom = strlen($value) <= 4096 ? json_decode($value, true, 4) : null;
        foreach (is_array($custom) ? $custom : [] as $key => $raw) {
            $valid = self::value($key, $raw);
            if ($valid !== null && !isset(self::NATIVE[$key])) $appearance[$key] = $valid;
        }
        return $appearance;
    }

    private static function ensure(DOMElement $parent, string $name): DOMElement
    {
        return self::child($parent, $name) ?? $parent->appendChild(
            $parent->ownerDocument->createElementNS($parent->namespaceURI, $name)
        );
    }

    public static function write(DOMElement $item, DOMElement $graphics, DOMElement $formatting, array $patch): void
    {
        $appearance = self::read($item, $graphics);
        foreach ($patch as $key => $raw) {
            $value = self::value((string)$key, $raw);
            if ($value === null) throw new InvalidArgumentException('Pengaturan gaya tidak valid.');
            $appearance[$key] = $value;
            if (!isset(self::NATIVE[$key])) continue;
            self::ensure($formatting, self::NATIVE[$key])->textContent = match ($key) {
                'textColor' => (string)(hexdec(substr($value, 1)) - 0x1000000),
                'textAlign' => ucfirst($value),
                'bold', 'italic', 'underline', 'strike' => $value ? 'true' : 'false',
                default => (string)$value,
            };
        }
        $custom = array_diff_key($appearance, self::NATIVE);
        if (!$custom) return;
        $data = self::extension($item);
        if (!$data) {
            $list = self::ensure($item, 'ExtendedAttributes');
            $data = $list->appendChild($item->ownerDocument->createElementNS($item->namespaceURI, 'ExtendedAttribute'));
            $data->setAttribute('Name', self::EXTENSION);
        }
        $data->setAttribute('Value', json_encode($custom, JSON_THROW_ON_ERROR));
    }
}
