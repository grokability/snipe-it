<?php

/*
 * Test strings for db column names  gathered from
 * http://www.omniglot.com/language/phrases/hovercraft.htm
 */

namespace Tests\Unit\Models;

use App\Models\CustomField;

test('format', function () {
    $customfield = CustomField::factory()->make(['format' => 'IP']);
    expect($customfield->getAttributes()['format'])->toEqual(CustomField::PREDEFINED_FORMATS['IP']); // this seems undocumented...
    expect($customfield->format)->toEqual('IP');
});

test('link for value replaces placeholder with value', function () {
    $customfield = CustomField::factory()->make(['link_template' => 'anydesk:{VALUE}']);

    expect($customfield->linkForValue('123456789'))->toEqual('anydesk:123456789');
});

test('link for value strips whitespace from value', function () {
    $customfield = CustomField::factory()->make(['link_template' => 'anydesk:{VALUE}']);

    expect($customfield->linkForValue(' 1 234 567 890 '))->toEqual('anydesk:1234567890');
});

test('link for value returns null for whitespace only value', function () {
    $customfield = CustomField::factory()->make(['link_template' => 'anydesk:{VALUE}']);

    expect($customfield->linkForValue('   '))->toBeNull();
});

test('link for value url encodes value but keeps at sign', function () {
    $customfield = CustomField::factory()->make(['link_template' => 'rustdesk://{VALUE}']);

    expect($customfield->linkForValue('config/abc?x=1'))->toEqual('rustdesk://config%2Fabc%3Fx%3D1');
    expect($customfield->linkForValue('pc@server'))->toEqual('rustdesk://pc@server');
});

test('link for value returns null without template or value', function () {
    expect(CustomField::factory()->make()->linkForValue('123456789'))->toBeNull();
    expect(CustomField::factory()->make(['link_template' => 'anydesk:{VALUE}'])->linkForValue(''))->toBeNull();
    expect(CustomField::factory()->make(['link_template' => 'anydesk:{VALUE}'])->linkForValue(null))->toBeNull();
});

test('link for value returns null for unsupported element', function () {
    $customfield = CustomField::factory()->make([
        'element' => 'textarea',
        'link_template' => 'anydesk:{VALUE}',
    ]);

    expect($customfield->linkForValue('123456789'))->toBeNull();
});

test('link for value returns null for unsafe template', function () {
    // Validation rejects this on save; guard the render path anyway for
    // values written to the database by other means.
    $customfield = CustomField::factory()->make(['link_template' => 'javascript:alert({VALUE})']);

    expect($customfield->linkForValue('1'))->toBeNull();
});

test('link template validity', function () {
    expect(CustomField::isValidLinkTemplate('anydesk:{VALUE}'))->toBeTrue();
    expect(CustomField::isValidLinkTemplate('rustdesk://{VALUE}'))->toBeTrue();
    expect(CustomField::isValidLinkTemplate('https://intranet.example.com/pc/{VALUE}'))->toBeTrue();

    expect(CustomField::isValidLinkTemplate('anydesk:'))->toBeFalse();
    expect(CustomField::isValidLinkTemplate('{VALUE}'))->toBeFalse();
    expect(CustomField::isValidLinkTemplate(' anydesk:{VALUE}'))->toBeFalse();
    expect(CustomField::isValidLinkTemplate('JavaScript:alert({VALUE})'))->toBeFalse();
    expect(CustomField::isValidLinkTemplate("java\tscript:alert({VALUE})"))->toBeFalse();
    expect(CustomField::isValidLinkTemplate('data:text/html,{VALUE}'))->toBeFalse();
    expect(CustomField::isValidLinkTemplate('vbscript:{VALUE}'))->toBeFalse();
});

test('db name ascii', function () {
    $customfield = new CustomField;
    $customfield->name = 'My hovercraft is full of eels';
    $customfield->id = 1337;
    expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_my_hovercraft_is_full_of_eels_1337');
});

// Western Europe
test('db name latin', function () {
    $customfield = new CustomField;
    $customfield->name = 'My hovercraft is full of eels';
    $customfield->id = 1337;
    expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_my_hovercraft_is_full_of_eels_1337');
});

// Asian
test('db name chinese', function () {
    $customfield = new CustomField;
    $customfield->name = '我的氣墊船裝滿了鱔魚';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_wo_de_qi_dian_chuan_zhuang_man_le_shan_yu_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_aecsae0ase1eaeaeoees_1337');
    }
});

test('db name japanese', function () {
    $customfield = new CustomField;
    $customfield->name = '私のホバークラフトは鰻でいっぱいです';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_sinohohakurafutoha_manteihhaitesu_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_caafafafaafcafafae0aaaaaaa_1337');
    }
});

test('db name korean', function () {
    $customfield = new CustomField;
    $customfield->name = '내 호버크라프트는 장어로 가득 차 있어요';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_nae_hobeokeulapeuteuneun_jang_eolo_gadeug_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_e_ie2ieiises_izieoe_e0e_i0_iziis_1337');
    }
});

// Nordic languages
test('db name non latin euro', function () {
    $customfield = new CustomField;
    $customfield->name = 'Mój poduszkowiec jest pełen węgorzy';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_moj_poduszkowiec_jest_pelen_wegorzy_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_ma3j_poduszkowiec_jest_peaen_waegorzy_1337');
    }
});

//
test('db name turkish', function () {
    $customfield = new CustomField;
    $customfield->name = 'Hoverkraftım yılan balığı dolu';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_hoverkraftim_yilan_baligi_dolu_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_hoverkraftaem_yaelan_balaeaeyae_dolu_1337');
    }
});

test('db name arabic', function () {
    $customfield = new CustomField;
    $customfield->name = 'حَوّامتي مُمْتِلئة بِأَنْقَلَيْسون';
    $customfield->id = 1337;
    if (function_exists('transliterator_transliterate')) {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_hwamty_mmtlyt_banqlyswn_1337');
    } else {
        expect($customfield->convertUnicodeDbSlug())->toEqual('_snipeit_ouzuuouoaus_uuuuoauuooc_ououzuuuuzuuzusuo_1337');
    }
});
