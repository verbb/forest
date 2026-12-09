<?php

use verbb\forest\helpers\Formats;
use Twig\Markup;

it('parses quoted CSV multiline records dialects and exactly one UTF8 BOM', function() {
    $text = "\xEF\xBB\xBFname,note\r\nAda,\"a,b\r\nc\"\r\nBob,\"a\"\"b\"\r\n";
    expect(Formats::csvDecode($text, true))->toBe([['name' => 'Ada', 'note' => "a,b\r\nc"], ['name' => 'Bob', 'note' => 'a"b']]);
    expect(Formats::csvDecode("a;b\rc;d\r", false, ';'))->toBe([['a', 'b'], ['c', 'd']]);
    expect(Formats::csvDecode("'a;b';c\n", false, ';', "'"))->toBe([['a;b', 'c']]);
    expect(Formats::csvDecode("\xEF\xBB\xBF\xEF\xBB\xBFa\n"))->toBe([["\xEF\xBB\xBFa"]]);
    expect(Formats::csvDecode("\na,b\n\n"))->toBe([[], ['a', 'b'], []]);
    expect(Formats::csvDecode(''))->toBe([]);
    expect(Formats::csvDecode('1,2', ['a', 'b']))->toBe([['a' => '1', 'b' => '2']]);
    expect(fn() => Formats::csvDecode("a,a\n1,2", true))->toThrow(InvalidArgumentException::class, 'duplicates');
    expect(fn() => Formats::csvDecode("a,b\n1", true))->toThrow(InvalidArgumentException::class, 'width');
    expect(fn() => Formats::csvDecode('"unclosed'))->toThrow(InvalidArgumentException::class, 'enclosure');
});

it('encodes CSV with explicit header order newline control and no implicit file APIs', function() {
    $rows = [['name' => 'Ada', 'note' => "a,b\nline"], ['name' => 'Bob', 'note' => 'a"b']];
    $encoded = Formats::csvEncode($rows, true, ',', '"', "\r\n");
    expect($encoded)->toBe("name,note\r\nAda,\"a,b\nline\"\r\nBob,\"a\"\"b\"\r\n");
    expect(Formats::csvDecode($encoded, true))->toBe($rows);
    expect(Formats::csvEncode([['b' => 2, 'a' => 1]], ['a', 'b']))->toBe("a,b\n1,2\n");
    expect(Formats::csvEncode([[1, 2]], ['a', 'b']))->toBe("a,b\n1,2\n");
    expect(Formats::csvEncode([], ['a', 'b']))->toBe('');
    expect(Formats::csvEncode([['a\\b', null, true]]))->toBe("a\\b,,1\n");
    expect(fn() => Formats::csvEncode([['a' => 1, 'b' => 2], ['b' => 3, 'a' => 4]], true))->toThrow(InvalidArgumentException::class, 'ordered keys');
    expect(fn() => Formats::csvEncode([[1]], ['a', 'b']))->toThrow(InvalidArgumentException::class, 'width');
    expect(fn() => Formats::csvEncode([[1]], false, '||'))->toThrow(InvalidArgumentException::class, 'delimiter');
    expect(fn() => Formats::csvEncode([[1]], false, ',', '"', "\r"))->toThrow(InvalidArgumentException::class, 'newline');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ rows|csv_encode|raw }}|{{ forest.csv_encode(rows)|raw }}|{{ csv_decode("a,b")[0][1] }}')->render(['rows' => [['a', 'b']]]))->toBe("a,b\n|a,b\n|b");
});

it('matches published RFC4648 Base32 vectors and lowercase hexadecimal encoding', function() {
    $vectors = ['' => '', 'f' => 'MY======', 'fo' => 'MZXQ====', 'foo' => 'MZXW6===', 'foob' => 'MZXW6YQ=', 'fooba' => 'MZXW6YTB', 'foobar' => 'MZXW6YTBOI======'];
    foreach ($vectors as $bytes => $encoded) {
        expect(Formats::base32Encode($bytes))->toBe($encoded);
        expect(Formats::base32Decode($encoded))->toBe($bytes);
    }
    $binary = implode('', array_map(chr(...), range(0, 255)));
    expect(Formats::base32Decode(Formats::base32Encode($binary)))->toBe($binary);
    expect(Formats::hexDecode(Formats::hexEncode($binary)))->toBe($binary);
    expect(Formats::hexEncode("\x00\xFF"))->toBe('00ff');
    expect(Formats::hexDecode('00FF'))->toBe("\x00\xFF");
    expect(Formats::hexDecode(''))->toBe('');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ bytes|base32_encode|base32_decode|hex_encode }}|{{ forest.hex_encode(bytes) }}|{{ hex_encode(hex_decode("FF")) }}')->render(['bytes' => "\x00\xFF"]))->toBe('00ff|00ff|ff');
});

it('rejects noncanonical binary encodings without leaking warnings', function() {
    foreach (['0', 'xx', '0xFF', "ff\n"] as $value) {
        expect(fn() => Formats::hexDecode($value))->toThrow(InvalidArgumentException::class, 'hexadecimal');
    }
    foreach (['MZ======', 'MZXR====', 'MZXW7===', 'MZXW6YR=', 'my======', 'MY', "MY======\n"] as $value) {
        expect(fn() => Formats::base32Decode($value))->toThrow(InvalidArgumentException::class, 'Base32');
    }
    expect(fn() => Formats::base32Encode(null))->toThrow(InvalidArgumentException::class, 'bytes');
});

it('roundtrips ordered XML records with mixed content namespaces comments CDATA and processing instructions', function() {
    $xml = '<r xmlns="urn:r" xmlns:x="urn:x" second="2" first="1" x:value="&amp;">before<x:item/>after<![CDATA[<raw>]]><!--note--><?target data?><plain xmlns="">text</plain></r>';
    $record = Formats::xmlDecode($xml);
    expect($record['name'])->toBe('r');
    expect($record['namespace'])->toBe('urn:r');
    expect(array_column($record['children'], 'type'))->toBe(['text', 'element', 'text', 'cdata', 'comment', 'pi', 'element']);
    expect($record['children'][1]['name'])->toBe('x:item');
    expect($record['children'][3]['value'])->toBe('<raw>');
    expect($record['children'][6]['namespace'])->toBeNull();
    expect(array_column(array_filter($record['attributes'], fn($attribute) => $attribute['namespace'] !== 'http://www.w3.org/2000/xmlns/'), 'name'))->toBe(['second', 'first', 'x:value']);
    $encoded = Formats::xmlEncode($record);
    expect($encoded)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>');
    expect(Formats::xmlDecode($encoded))->toBe($record);
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ (xml|xml_decode).name }}')->render(compact('xml')))->toBe('r');
    expect($twig->createTemplate('{{ forest.xml_encode(node)|raw }}')->render(['node' => $record]))->toBe($encoded);
});

it('rejects XML declarations of entities malformed records invalid names and unsafe node delimiters', function() {
    $node = ['type' => 'element', 'name' => 'root', 'namespace' => null, 'attributes' => [], 'children' => []];
    foreach (['<!DOCTYPE r SYSTEM "file:///etc/passwd"><r/>', '<r>&unknown;</r>', '<r><x:item/></r>', '<r>', '<r/><other/>'] as $xml) {
        expect(fn() => Formats::xmlDecode($xml))->toThrow(InvalidArgumentException::class);
    }
    expect(Formats::xmlDecode('<r><![CDATA[<!DOCTYPE text>]]></r>')['children'][0]['value'])->toBe('<!DOCTYPE text>');
    expect(fn() => Formats::xmlEncode(array_replace($node, ['name' => 'bad name'])))->toThrow(InvalidArgumentException::class, 'name');
    expect(fn() => Formats::xmlEncode($node + ['unknown' => true]))->toThrow(InvalidArgumentException::class, 'fields');
    foreach ([['type' => 'comment', 'value' => 'bad--comment'], ['type' => 'cdata', 'value' => 'bad]]>data'], ['type' => 'pi', 'target' => 'xml', 'value' => 'bad'], ['type' => 'text', 'value' => "\x01"]] as $child) {
        expect(fn() => Formats::xmlEncode(array_replace($node, ['children' => [$child]])))->toThrow(InvalidArgumentException::class);
    }
    $attribute = ['name' => 'a', 'namespace' => null, 'value' => 'x'];
    expect(fn() => Formats::xmlEncode(array_replace($node, ['attributes' => [$attribute, $attribute]])))->toThrow(InvalidArgumentException::class, 'duplicate');
    $conflict = array_replace($node, ['name' => 'x:root', 'namespace' => 'urn:x', 'attributes' => [['name' => 'x:a', 'namespace' => 'urn:other', 'value' => 'x']]]);
    expect(fn() => Formats::xmlEncode($conflict))->toThrow(InvalidArgumentException::class, 'conflicts');
    $previous = libxml_use_internal_errors(true);
    try {
        expect(fn() => Formats::xmlDecode('<r>'))->toThrow(InvalidArgumentException::class);
        expect(libxml_use_internal_errors())->toBeTrue();
    } finally {
        libxml_use_internal_errors($previous);
    }
});

it('encodes rows whose column names are numeric', function() {
    expect(Formats::csvEncode(Formats::csvDecode("2024,2025\n1,2", true), true))->toBe("2024,2025\n1,2\n");
    expect(Formats::csvEncode([['a' => 1, '2025' => 2]], true))->toBe("a,2025\n1,2\n");
});

it('writes back the element names and namespace declarations it read', function(string $xml) {
    expect(Formats::xmlEncode(Formats::xmlDecode($xml)))->toBe('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml . "\n");
})->with([
    '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div xmlns="http://www.w3.org/1999/xhtml"><p>x</p></div></foreignObject></svg>',
    '<r xmlns="urn:1"><c xmlns="urn:2"><d/></c><e/></r>',
    '<a:r xmlns:a="urn:1"><a:c xmlns:a="urn:2"><a:d/></a:c></a:r>',
]);

it('builds data URIs, percent-encoding text and SVG and base64-encoding other types', function() {
    expect(Formats::dataUri('<svg xmlns="http://www.w3.org/2000/svg"/>'))->toBe('data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%2F%3E');
    expect(Formats::dataUri("<?xml version=\"1.0\"?>\n<!-- icon -->\n<svg/>"))->toStartWith('data:image/svg+xml,');
    expect(Formats::dataUri(new Markup('<svg></svg>', 'UTF-8')))->toBe('data:image/svg+xml,%3Csvg%3E%3C%2Fsvg%3E');
    expect(Formats::dataUri('hello'))->toBe('data:text/plain,hello');
    expect(Formats::dataUri("\x89PNG"))->toBe('data:application/octet-stream;base64,iVBORw==');
    expect(Formats::dataUri("\x89PNG", 'image/png'))->toBe('data:image/png;base64,iVBORw==');
    expect(Formats::dataUri('a b', 'text/plain', ['charset' => 'utf-8']))->toBe('data:text/plain;charset=utf-8,a%20b');
    expect(Formats::dataUri('{"a":1}', 'application/ld+json'))->toBe('data:application/ld+json,%7B%22a%22%3A1%7D');
    expect(Formats::dataUri('', 'Image/PNG'))->toBe('data:image/png;base64,');
    expect(Formats::dataUri(null))->toBe('data:text/plain,');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'Hi'|data_uri }}|{{ data_uri('Hi', 'text/html', {charset: 'utf-8'}) }}|{{ hex_decode('00ff')|data_uri('application/octet-stream') }}")->render())->toBe('data:text/plain,Hi|data:text/html;charset=utf-8,Hi|data:application/octet-stream;base64,AP8=');
    expect(fn() => Formats::dataUri('x', 'png'))->toThrow(InvalidArgumentException::class, 'mime');
    expect(fn() => Formats::dataUri('x', 'text/plain;charset=utf-8'))->toThrow(InvalidArgumentException::class, 'mime');
    expect(fn() => Formats::dataUri('x', null, ['bad name' => 'x']))->toThrow(InvalidArgumentException::class, 'parameters');
    expect(fn() => Formats::dataUri('x', null, ['charset' => ['x']]))->toThrow(InvalidArgumentException::class, 'parameters');
    expect(fn() => Formats::dataUri('x', null, 'charset'))->toThrow(InvalidArgumentException::class, 'parameters');
    expect(fn() => Formats::dataUri(5))->toThrow(InvalidArgumentException::class, 'data');
});
