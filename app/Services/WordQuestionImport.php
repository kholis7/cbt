<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use ZipArchive;

class WordQuestionImport
{
    private const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const MATH = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    public static function fields(int $options): array
    {
        return ['Soal', ...array_map(fn ($letter) => 'Opsi '.$letter, range('A', chr(64 + $options))), 'Kunci'];
    }

    public static function plainText(array $parts): string
    {
        return trim(implode('', array_map(fn (array $part) => match ($part[0]) {
            'text' => $part[1],
            'math' => '[Rumus]',
            'image' => '[Gambar]',
            default => ' ',
        }, $parts)));
    }

    public function read(UploadedFile $file, int $options): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['word_file' => 'Dokumen Word tidak dapat dibuka.']);
        }

        try {
            $document = $this->xml($zip, 'word/document.xml');
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', self::WORD);
            $tables = $xpath->query('/w:document/w:body/w:tbl');
            if ($tables->length < 1 || $tables->length > 100) {
                throw new InvalidArgumentException('Gunakan template Word dengan 1 sampai 100 tabel soal.');
            }

            $relationships = [];
            if ($zip->locateName('word/_rels/document.xml.rels') !== false) {
                foreach ($this->xml($zip, 'word/_rels/document.xml.rels')->documentElement->childNodes as $relationship) {
                    if ($relationship instanceof DOMElement && $relationship->localName === 'Relationship'
                        && $relationship->getAttribute('Type') === self::REL.'/image'
                        && ! $relationship->hasAttribute('TargetMode')) {
                        $relationships[$relationship->getAttribute('Id')] = $relationship->getAttribute('Target');
                    }
                }
            }

            $questions = $errors = $images = [];
            $imageBytes = 0;
            $fields = self::fields($options);
            foreach ($tables as $index => $table) {
                $number = $index + 1;
                try {
                    $labels = [];
                    $cells = [];
                    foreach ($xpath->query('./w:tr', $table) as $row) {
                        $columns = $xpath->query('./w:tc', $row);
                        if ($columns->length !== 2) {
                            throw new InvalidArgumentException('Setiap baris harus memiliki dua kolom sesuai template.');
                        }
                        $label = trim($columns->item(0)->textContent);
                        $labels[] = $label;
                        $cells[$label] = $columns->item(1);
                    }
                    if ($labels !== ['Nomor Soal', ...$fields]) {
                        throw new InvalidArgumentException('Label atau jumlah opsi berbeda dari template bank soal ini.');
                    }

                    $content = [];
                    foreach (array_slice($fields, 0, -1) as $field) {
                        try {
                            $parts = $this->content($cells[$field], function (DOMElement $drawing) use ($zip, $relationships, &$images, &$imageBytes) {
                                return $this->image($drawing, $zip, $relationships, $images, $imageBytes);
                            });
                            if ($parts === []) {
                                throw new InvalidArgumentException('Isi teks, rumus, atau gambar.');
                            }
                            $limit = $field === 'Soal' ? 20000 : 2000;
                            if (mb_strlen(self::plainText($parts)) > $limit) {
                                throw new InvalidArgumentException("Teks melebihi batas {$limit} karakter.");
                            }
                            $content[] = $parts;
                        } catch (InvalidArgumentException $exception) {
                            throw new InvalidArgumentException($field.' — '.$exception->getMessage(), previous: $exception);
                        }
                    }
                    $key = strtoupper(trim($cells['Kunci']->textContent));
                    if (! in_array($key, range('A', chr(64 + $options)), true)) {
                        throw new InvalidArgumentException('Kunci harus berupa satu huruf opsi yang tersedia.');
                    }
                    $questions[] = ['number' => $number, 'content' => $content, 'key' => ord($key) - 65];
                } catch (InvalidArgumentException $exception) {
                    $errors[] = "Soal {$number}: ".$exception->getMessage();
                }
            }

            return compact('questions', 'errors', 'images');
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['word_file' => $exception->getMessage()]);
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $path): DOMDocument
    {
        $xml = $zip->getFromName($path, 2 * 1024 * 1024 + 1);
        $document = new DOMDocument;
        if ($xml === false || strlen($xml) > 2 * 1024 * 1024
            || ! @$document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
            throw new InvalidArgumentException('Struktur dokumen Word tidak valid atau terlalu besar.');
        }

        return $document;
    }

    private function content(DOMElement $node, callable $image): array
    {
        if ($node->namespaceURI === self::MATH && in_array($node->localName, ['oMath', 'oMathPara'], true)) {
            return [['math', '<math xmlns="http://www.w3.org/1998/Math/MathML">'.$this->math($node).'</math>']];
        }
        if ($node->namespaceURI !== self::WORD) {
            throw new InvalidArgumentException('Format objek tidak didukung. Gunakan Equation Word atau gambar sebaris.');
        }

        return match ($node->localName) {
            't' => [['text', $node->textContent]],
            'tab' => [['text', ' ']],
            'br', 'cr' => [['break', '']],
            'drawing' => [['image', $image($node)]],
            'tcPr', 'pPr', 'rPr', 'bookmarkStart', 'bookmarkEnd', 'proofErr', 'lastRenderedPageBreak' => [],
            'tc', 'p', 'r', 'hyperlink' => $this->children($node, $image),
            default => throw new InvalidArgumentException('Format objek tidak didukung. Gunakan Equation Word atau gambar sebaris.'),
        };
    }

    private function children(DOMElement $node, callable $image): array
    {
        $parts = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                array_push($parts, ...$this->content($child, $image));
            }
        }
        if ($node->localName !== 'tc') {
            return $node->localName === 'p' && $parts !== [] ? [...$parts, ['break', '']] : $parts;
        }

        while ($parts !== [] && end($parts)[0] === 'break') {
            array_pop($parts);
        }

        foreach ($parts as [$type, $value]) {
            if (in_array($type, ['math', 'image'], true) || ($type === 'text' && trim($value) !== '')) {
                return $parts;
            }
        }

        return [];
    }

    private function image(DOMElement $node, ZipArchive $zip, array $relationships, array &$images, int &$imageBytes): string
    {
        $blips = $node->getElementsByTagNameNS(self::DRAWING, 'blip');
        $inline = $node->firstElementChild;
        if ($inline?->localName !== 'inline' || $blips->length !== 1) {
            throw new InvalidArgumentException('Gunakan satu gambar dengan tata letak Sejajar dengan Teks.');
        }
        foreach ($node->getElementsByTagNameNS(self::DRAWING, 'srcRect') as $crop) {
            foreach (['l', 't', 'r', 'b'] as $edge) {
                if ((int) $crop->getAttribute($edge) !== 0) {
                    throw new InvalidArgumentException('Potong gambar di luar Word, lalu sisipkan kembali hasil potongannya.');
                }
            }
        }

        $id = $blips->item(0)->getAttributeNS(self::REL, 'embed');
        $target = $relationships[$id] ?? '';
        if (! preg_match('~\Amedia/[a-zA-Z0-9_.-]+\z~', $target)) {
            throw new InvalidArgumentException('Gambar harus tertanam di dalam dokumen Word.');
        }
        $data = $zip->getFromName('word/'.$target, 2 * 1024 * 1024 + 1);
        if ($data === false || strlen($data) > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('Gambar tidak ditemukan atau melebihi 2 MB.');
        }
        $size = @getimagesizefromstring($data);
        $extension = match ($size['mime'] ?? '') {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            default => throw new InvalidArgumentException('Gunakan gambar PNG atau JPEG.'),
        };
        if ($size[0] * $size[1] > 20000000) {
            throw new InvalidArgumentException('Resolusi gambar melebihi 20 megapiksel.');
        }
        $name = 'word-'.hash('sha256', $data).'.'.$extension;
        $imageBytes += strlen($data);
        if ($imageBytes > 8 * 1024 * 1024) {
            throw new InvalidArgumentException('Total gambar melebihi 8 MB. Bagi soal ke beberapa dokumen.');
        }
        $images[$name] = $data;

        return $name;
    }

    private function math(DOMElement $node): string
    {
        if ($node->namespaceURI !== self::MATH) {
            throw new InvalidArgumentException('Gunakan Equation Word untuk rumus.');
        }
        $part = fn (string $name) => $this->mathPart($node, $name);
        $inner = fn () => implode('', array_map($this->math(...), array_filter(
            iterator_to_array($node->childNodes),
            fn ($child) => $child instanceof DOMElement
                && ! str_ends_with($child->localName, 'Pr'),
        )));

        return match ($node->localName) {
            'oMath', 'oMathPara', 'r' => $inner(),
            'e', 'num', 'den', 'deg', 'sup', 'sub' => '<mrow>'.$inner().'</mrow>',
            't' => $this->mathText($node->textContent),
            'f' => '<mfrac>'.$part('num').$part('den').'</mfrac>',
            'sSup' => '<msup>'.$part('e').$part('sup').'</msup>',
            'sSub' => '<msub>'.$part('e').$part('sub').'</msub>',
            'sSubSup' => '<msubsup>'.$part('e').$part('sub').$part('sup').'</msubsup>',
            'rad' => trim(($this->directMathElements($node, 'deg')[0] ?? null)?->textContent ?? '') !== ''
                ? '<mroot>'.$part('e').$part('deg').'</mroot>' : '<msqrt>'.$part('e').'</msqrt>',
            'm' => '<mtable>'.$inner().'</mtable>',
            'mr' => '<mtr>'.implode('', array_map(
                fn ($cell) => '<mtd>'.$this->math($cell).'</mtd>',
                $this->directMathElements($node, 'e'),
            )).'</mtr>',
            'd' => $this->delimiter($node),
            default => throw new InvalidArgumentException('Jenis rumus belum didukung. Gunakan pangkat, akar, pecahan, matriks, atau unggah gambar rumus.'),
        };
    }

    private function directMathElements(DOMElement $node, string $name): array
    {
        return array_values(array_filter(iterator_to_array($node->childNodes), fn ($child) => $child instanceof DOMElement
            && $child->namespaceURI === self::MATH && $child->localName === $name));
    }

    private function mathPart(DOMElement $node, string $name): string
    {
        $part = $this->directMathElements($node, $name)[0] ?? null;
        if (! $part) {
            throw new InvalidArgumentException('Struktur rumus belum lengkap.');
        }

        return $this->math($part);
    }

    private function mathText(string $text): string
    {
        preg_match_all('/\p{L}+|\p{N}+(?:[.,]\p{N}+)?|[^\s]/u', $text, $tokens);
        return implode('', array_map(function (string $token) {
            $tag = preg_match('/^\p{N}/u', $token) ? 'mn' : (preg_match('/^\p{L}/u', $token) ? 'mi' : 'mo');
            return "<{$tag}>".e($token)."</{$tag}>";
        }, $tokens[0]));
    }

    private function delimiter(DOMElement $node): string
    {
        $properties = $this->directMathElements($node, 'dPr')[0] ?? null;
        $symbol = function (string $name, string $default) use ($properties) {
            $element = $properties ? ($this->directMathElements($properties, $name)[0] ?? null) : null;
            return $element ? $element->getAttributeNS(self::MATH, 'val') : $default;
        };
        $expressions = array_map($this->math(...), $this->directMathElements($node, 'e'));

        return '<mrow><mo stretchy="true">'.e($symbol('begChr', '(')).'</mo>'
            .implode('<mo>'.e($symbol('sepChr', '|')).'</mo>', $expressions)
            .'<mo stretchy="true">'.e($symbol('endChr', ')')).'</mo></mrow>';
    }
}
