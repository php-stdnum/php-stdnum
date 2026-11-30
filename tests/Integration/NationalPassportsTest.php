<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\DriverManager;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\Types\Generated\GbPassportType;
use Stdnum\Doctrine\Types\Generated\UsPassportType;
use Stdnum\GB\Passport as GbPassport;
use Stdnum\GB\PassportFormat as GbPassportFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Laravel\Rules\IdentifierRule;
use Stdnum\Registry\Registry;
use Stdnum\Symfony\Form\DataTransformer\IdentifierToStringTransformer;
use Stdnum\Symfony\Serializer\IdentifierNormalizer;
use Stdnum\Symfony\Validator\Identifier;
use Stdnum\TravelDocument\Td3;
use Stdnum\US\Passport as UsPassport;
use Stdnum\US\PassportFormat as UsPassportFormat;
use Stdnum\Verification\ExistenceVerifiable;
use Symfony\Component\Validator\Validation;

// State Department SPECIMEN and an independently constructed leading-zero GB
// structural example. Neither establishes allocation, identity or nonassignment.
dataset('national passports', [
    'AM qualified subset' => ['am.passport', \Stdnum\AM\Passport::class, 'AM', 'AA0200001', 'AA020000X', \Stdnum\AM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AmPassportType::class],
    'IN qualified subset' => ['in.passport', \Stdnum\IN\Passport::class, 'IN', 'A0000001', 'A000000X', \Stdnum\IN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\InPassportType::class],
    'CN qualified subset' => ['cn.passport', \Stdnum\CN\Passport::class, 'CN', 'EA0000000', 'EA000000X', \Stdnum\CN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CnPassportType::class],
    'MX qualified subset' => ['mx.passport', \Stdnum\MX\Passport::class, 'MX', 'G00000001', 'G0000000X', \Stdnum\MX\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MxPassportType::class],
    'KR qualified subset' => ['kr.passport', \Stdnum\KR\Passport::class, 'KR', 'M000A0000', 'M000A000X', \Stdnum\KR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\KrPassportType::class],
    'AR qualified subset' => ['ar.passport', \Stdnum\AR\Passport::class, 'AR', 'AAL000001', 'AAL00001X', \Stdnum\AR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ArPassportType::class],
    'VN qualified subset' => ['vn.passport', \Stdnum\VN\Passport::class, 'VN', 'P00000001', 'P0000000X', \Stdnum\VN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\VnPassportType::class],
    'CO qualified subset' => ['co.passport', \Stdnum\CO\Passport::class, 'CO', 'AV000001', 'AV00000A', \Stdnum\CO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CoPassportType::class],
    'SG qualified subset' => ['sg.passport', \Stdnum\SG\Passport::class, 'SG', 'E0012345A', 'E00123450', \Stdnum\SG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SgPassportType::class],
    'NZ qualified subset' => ['nz.passport', \Stdnum\NZ\Passport::class, 'NZ', 'EA001234', 'EA00123A', \Stdnum\NZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\NzPassportType::class],
    'TW qualified subset' => ['tw.passport', \Stdnum\TW\Passport::class, 'TW', '300123456', '30012345A', \Stdnum\TW\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TwPassportType::class],
    'CL qualified subset' => ['cl.passport', \Stdnum\CL\Passport::class, 'CL', 'P00123456', 'P0012345A', \Stdnum\CL\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ClPassportType::class],
    'IR qualified subset' => ['ir.passport', \Stdnum\IR\Passport::class, 'IR', 'S00123456', 'S0012345A', \Stdnum\IR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\IrPassportType::class],
    'PE qualified subset' => ['pe.passport', \Stdnum\PE\Passport::class, 'PE', '000123456', '00012345A', \Stdnum\PE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PePassportType::class],
    'GH qualified subset' => ['gh.passport', \Stdnum\GH\Passport::class, 'GH', 'H0000042', 'H000004<', \Stdnum\GH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GhPassportType::class],
    'TZ qualified subset' => ['tz.passport', \Stdnum\TZ\Passport::class, 'TZ', 'TZZ000042', 'TZZ00004<', \Stdnum\TZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TzPassportType::class],
    'AO qualified subset' => ['ao.passport', \Stdnum\AO\Passport::class, 'AO', 'N0000042', 'N000004<', \Stdnum\AO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AoPassportType::class],
    'TT qualified subset' => ['tt.passport', \Stdnum\TT\Passport::class, 'TT', 'TA000042', 'TA00004<', \Stdnum\TT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TtPassportType::class],
    'UY qualified subset' => ['uy.passport', \Stdnum\UY\Passport::class, 'UY', 'D000042', 'D00004<', \Stdnum\UY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\UyPassportType::class],
    'FJ qualified subset' => ['fj.passport', \Stdnum\FJ\Passport::class, 'FJ', '000042', '00004<', \Stdnum\FJ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\FjPassportType::class],
    'JM qualified subset' => ['jm.passport', \Stdnum\JM\Passport::class, 'JM', 'A0000042', 'A000004<', \Stdnum\JM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\JmPassportType::class],
    'DZ qualified subset' => ['dz.passport', \Stdnum\DZ\Passport::class, 'DZ', '0000042', '000004<', \Stdnum\DZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\DzPassportType::class],
    'LK qualified subset' => ['lk.passport', \Stdnum\LK\Passport::class, 'LK', 'N0000042', 'N000004<', \Stdnum\LK\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LkPassportType::class],
    'AF qualified subset' => ['af.passport', \Stdnum\AF\Passport::class, 'AF', 'O0000042', 'O000004<', \Stdnum\AF\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AfPassportType::class],
    'SN qualified subset' => ['sn.passport', \Stdnum\SN\Passport::class, 'SN', '000042', '00004<', \Stdnum\SN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SnPassportType::class],
    'TN qualified subset' => ['tn.passport', \Stdnum\TN\Passport::class, 'TN', 'Y000042', 'Y00004<', \Stdnum\TN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TnPassportType::class],
    'ZM qualified subset' => ['zm.passport', \Stdnum\ZM\Passport::class, 'ZM', 'ZN000042', 'ZN00004<', \Stdnum\ZM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ZmPassportType::class],
    'DO qualified subset' => ['do.passport', \Stdnum\DO\Passport::class, 'DO', 'SC0000420', 'SC000042<', \Stdnum\DO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\DoPassportType::class],
    'HT qualified subset' => ['ht.passport', \Stdnum\HT\Passport::class, 'HT', 'PP0000042', 'PP000004<', \Stdnum\HT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\HtPassportType::class],
    'CU qualified subset' => ['cu.passport', \Stdnum\CU\Passport::class, 'CU', 'B000042', 'B00004<', \Stdnum\CU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CuPassportType::class],
    'CI qualified subset' => ['ci.passport', \Stdnum\CI\Passport::class, 'CI', '58CI00042', '58CI0004<', \Stdnum\CI\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CiPassportType::class],
    'BS qualified subset' => ['bs.passport', \Stdnum\BS\Passport::class, 'BS', 'ER0000042', 'ER000004<', \Stdnum\BS\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BsPassportType::class],
    'VE qualified subset' => ['ve.passport', \Stdnum\VE\Passport::class, 'VE', '000000042', '00000004<', \Stdnum\VE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\VePassportType::class],
    'GT qualified subset' => ['gt.passport', \Stdnum\GT\Passport::class, 'GT', '000000042', '00000004<', \Stdnum\GT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GtPassportType::class],
    'AG qualified subset' => ['ag.passport', \Stdnum\AG\Passport::class, 'AG', 'A000042', 'A00004<', \Stdnum\AG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AgPassportType::class],
    'LB qualified subset' => ['lb.passport', \Stdnum\LB\Passport::class, 'LB', 'RL0000042', 'RL000004<', \Stdnum\LB\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LbPassportType::class],
    'OM qualified subset' => ['om.passport', \Stdnum\OM\Passport::class, 'OM', '00000042', '0000004<', \Stdnum\OM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\OmPassportType::class],
    'WS qualified subset' => ['ws.passport', \Stdnum\WS\Passport::class, 'WS', 'T161042', 'T16104<', \Stdnum\WS\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\WsPassportType::class],
    'GY qualified subset' => ['gy.passport', \Stdnum\GY\Passport::class, 'GY', 'R0000042', 'R000004<', \Stdnum\GY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GyPassportType::class],
    'KH qualified subset' => ['kh.passport', \Stdnum\KH\Passport::class, 'KH', 'N0000042', 'N000004<', \Stdnum\KH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\KhPassportType::class],
    'CR qualified subset' => ['cr.passport', \Stdnum\CR\Passport::class, 'CR', '102340056', '10234005<', \Stdnum\CR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CrPassportType::class],
    'SV qualified subset' => ['sv.passport', \Stdnum\SV\Passport::class, 'SV', 'A00000042', 'A0000004<', \Stdnum\SV\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SvPassportType::class],
    'TJ qualified subset' => ['tj.passport', \Stdnum\TJ\Passport::class, 'TJ', '000000042', '00000004<', \Stdnum\TJ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TjPassportType::class],
    'BZ qualified subset' => ['bz.passport', \Stdnum\BZ\Passport::class, 'BZ', 'P0000042', 'P000004<', \Stdnum\BZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BzPassportType::class],
    'GD qualified subset' => ['gd.passport', \Stdnum\GD\Passport::class, 'GD', 'G0000047', 'G000004<', \Stdnum\GD\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GdPassportType::class],
    'EG qualified subset' => ['eg.passport', \Stdnum\EG\Passport::class, 'EG', 'A00000042', 'A0000004<', \Stdnum\EG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\EgPassportType::class],
    'XK qualified subset' => ['xk.passport', \Stdnum\XK\Passport::class, 'XK', 'P00000042', 'P0000004<', \Stdnum\XK\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\XkPassportType::class],
    'MT qualified subset' => ['mt.passport', \Stdnum\MT\Passport::class, 'MT', '0000042', '000004<', \Stdnum\MT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MtPassportType::class],
    'UG qualified subset' => ['ug.passport', \Stdnum\UG\Passport::class, 'UG', 'A00000042', 'A0000004<', \Stdnum\UG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\UgPassportType::class],
    'SA qualified subset' => ['sa.passport', \Stdnum\SA\Passport::class, 'SA', 'G000042', 'G00004<', \Stdnum\SA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SaPassportType::class],
    'YE qualified subset' => ['ye.passport', \Stdnum\YE\Passport::class, 'YE', '00000042', '0000004<', \Stdnum\YE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\YePassportType::class],
    'DM qualified subset' => ['dm.passport', \Stdnum\DM\Passport::class, 'DM', 'R0000042', 'R000004<', \Stdnum\DM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\DmPassportType::class],
    'PY qualified subset' => ['py.passport', \Stdnum\PY\Passport::class, 'PY', 'A014682', 'A01468<', \Stdnum\PY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PyPassportType::class],
    'EC qualified subset' => ['ec.passport', \Stdnum\EC\Passport::class, 'EC', 'B1463001', 'B146300<', \Stdnum\EC\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\EcPassportType::class],
    'LA qualified subset' => ['la.passport', \Stdnum\LA\Passport::class, 'LA', 'P0000042', 'P000004<', \Stdnum\LA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LaPassportType::class],
    'QA qualified subset' => ['qa.passport', \Stdnum\QA\Passport::class, 'QA', '00012345', '0001234A', \Stdnum\QA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\QaPassportType::class],
    'MY qualified subset' => ['my.passport', \Stdnum\MY\Passport::class, 'MY', 'A00000001', 'A0000000X', \Stdnum\MY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MyPassportType::class],
    'TH qualified subset' => ['th.passport', \Stdnum\TH\Passport::class, 'TH', 'AA0000001', 'AA000000X', \Stdnum\TH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ThPassportType::class],
    'ZA qualified subset' => ['za.passport', \Stdnum\ZA\Passport::class, 'ZA', 'A00123456', 'E00123456', \Stdnum\ZA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ZaPassportType::class],
    'ZA Maxi' => ['za.passport', \Stdnum\ZA\Passport::class, 'ZA', 'M00123456', 'E00123456', \Stdnum\ZA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ZaPassportType::class],
    'ZA historical' => ['za.passport', \Stdnum\ZA\Passport::class, 'ZA', '000123456', 'E00123456', \Stdnum\ZA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ZaPassportType::class],
    'NG qualified subset' => ['ng.passport', \Stdnum\NG\Passport::class, 'NG', 'A00000001', 'A0000000X', \Stdnum\NG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\NgPassportType::class],
    'PH qualified subset' => ['ph.passport', \Stdnum\PH\Passport::class, 'PH', 'P0000001A', 'P00000010', \Stdnum\PH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PhPassportType::class],
    'PK qualified subset' => ['pk.passport', \Stdnum\PK\Passport::class, 'PK', 'AB0000001', 'AB000000X', \Stdnum\PK\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PkPassportType::class],
    'PH historical ordinary' => ['ph.passport', \Stdnum\PH\Passport::class, 'PH', 'AA0000001', 'AA000000X', \Stdnum\PH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PhPassportType::class],
    'CN historical G' => ['cn.passport', \Stdnum\CN\Passport::class, 'CN', 'G00000000', 'G0000000X', \Stdnum\CN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CnPassportType::class],
    'CN original E' => ['cn.passport', \Stdnum\CN\Passport::class, 'CN', 'E00000000', 'E0000000X', \Stdnum\CN\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CnPassportType::class],
    'MX historical assigned number' => ['mx.passport', \Stdnum\MX\Passport::class, 'MX', '00000000001', '0000000000X', \Stdnum\MX\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MxPassportType::class],
    'KR historical ordinary electronic' => ['kr.passport', \Stdnum\KR\Passport::class, 'KR', 'M00000000', 'M0000000X', \Stdnum\KR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\KrPassportType::class],
    'AZ qualified subset' => ['az.passport', \Stdnum\AZ\Passport::class, 'AZ', 'C00000001', 'C0000000X', \Stdnum\AZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AzPassportType::class],
    'KZ qualified subset' => ['kz.passport', \Stdnum\KZ\Passport::class, 'KZ', 'N00000001', 'N0000000X', \Stdnum\KZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\KzPassportType::class],
    'UZ qualified subset' => ['uz.passport', \Stdnum\UZ\Passport::class, 'UZ', 'AA0000001', 'AA000000X', \Stdnum\UZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\UzPassportType::class],
    'BY qualified subset' => ['by.passport', \Stdnum\BY\Passport::class, 'BY', 'AA0000001', 'AA000000X', \Stdnum\BY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ByPassportType::class],
    'RU qualified subset' => ['ru.passport', \Stdnum\RU\Passport::class, 'RU', '621234567', '62123456X', \Stdnum\RU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\RuPassportType::class],
    'TR qualified subset' => ['tr.passport', \Stdnum\TR\Passport::class, 'TR', 'U00123456', 'U0012345X', \Stdnum\TR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\TrPassportType::class],
    'GE qualified subset' => ['ge.passport', \Stdnum\GE\Passport::class, 'GE', '25AA12345', '25AA1234X', \Stdnum\GE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GePassportType::class],
    'AD qualified subset' => ['ad.passport', \Stdnum\AD\Passport::class, 'AD', 'PP0000001', 'PP000000X', \Stdnum\AD\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AdPassportType::class],
    'SM qualified subset' => ['sm.passport', \Stdnum\SM\Passport::class, 'SM', 'O100001', '0100001', \Stdnum\SM\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SmPassportType::class],
    'LI qualified subset' => ['li.passport', \Stdnum\LI\Passport::class, 'LI', 'R00536', 'R0053X', \Stdnum\LI\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LiPassportType::class],
    'AL qualified subset' => ['al.passport', \Stdnum\AL\Passport::class, 'AL', 'XB0003311', 'XB000331X', \Stdnum\AL\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AlPassportType::class],
    'BA qualified subset' => ['ba.passport', \Stdnum\BA\Passport::class, 'BA', 'W0012345', 'W001234X', \Stdnum\BA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BaPassportType::class],
    'ME qualified subset' => ['me.passport', \Stdnum\ME\Passport::class, 'ME', 'A00123456', 'A0012345<', \Stdnum\ME\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MePassportType::class],
    'MD qualified subset' => ['md.passport', \Stdnum\MD\Passport::class, 'MD', 'BP0000000', 'BP000000X', \Stdnum\MD\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\MdPassportType::class],
    'UA qualified subset' => ['ua.passport', \Stdnum\UA\Passport::class, 'UA', 'GR000000', 'GR00000X', \Stdnum\UA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\UaPassportType::class],
    'RS qualified subset' => ['rs.passport', \Stdnum\RS\Passport::class, 'RS', '000123456', '00012345X', \Stdnum\RS\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\RsPassportType::class],
    'NO qualified subset' => ['no.passport', \Stdnum\NO\Passport::class, 'NO', 'CCC002251', 'CCC00225X', \Stdnum\NO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\NoPassportType::class],
    'CH qualified subset' => ['ch.passport', \Stdnum\CH\Passport::class, 'CH', 'X0000001', 'I0000001', \Stdnum\CH\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ChPassportType::class],
    'LV historical citizen' => ['lv.passport', \Stdnum\LV\Passport::class, 'LV', 'LV0000000', 'LV000000X', \Stdnum\LV\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LvPassportType::class],
    'BG historical receiving' => ['bg.passport', \Stdnum\BG\Passport::class, 'BG', '000123456', '00012345X', \Stdnum\BG\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BgPassportType::class],
    'HR ordinary 2009 and 2015' => ['hr.passport', \Stdnum\HR\Passport::class, 'HR', '007007007', '00700700X', \Stdnum\HR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\HrPassportType::class],
    'CZ historical regional seven' => ['cz.passport', \Stdnum\CZ\Passport::class, 'CZ', '0012345', '001234X', \Stdnum\CZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CzPassportType::class],
    'CZ historical eight' => ['cz.passport', \Stdnum\CZ\Passport::class, 'CZ', '10000000', '1000000X', \Stdnum\CZ\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CzPassportType::class],
    'SK historical 2008 B' => ['sk.passport', \Stdnum\SK\Passport::class, 'SK', 'B0000000', 'B000000X', \Stdnum\SK\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SkPassportType::class],
    // Independently qualified lexical boundaries; no generation, allocation or class inference.
    'GR current' => ['gr.passport', \Stdnum\GR\Passport::class, 'GR', 'AA0000000', 'AA000000X', \Stdnum\GR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\GrPassportType::class],
    'AT historical seven' => ['at.passport', \Stdnum\AT\Passport::class, 'AT', 'A0000000', 'A000000X', \Stdnum\AT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AtPassportType::class],
    'AT historical eight' => ['at.passport', \Stdnum\AT\Passport::class, 'AT', 'A00000000', 'A0000000X', \Stdnum\AT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AtPassportType::class],
    'AT current' => ['at.passport', \Stdnum\AT\Passport::class, 'AT', 'AP0000000', 'AP000000X', \Stdnum\AT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AtPassportType::class],
    'HU ordinary' => ['hu.passport', \Stdnum\HU\Passport::class, 'HU', 'AA0000000', 'AA000000X', \Stdnum\HU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\HuPassportType::class],
    'HU temporary' => ['hu.passport', \Stdnum\HU\Passport::class, 'HU', 'AA000000', 'AA00000X', \Stdnum\HU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\HuPassportType::class],
    'LU historical six' => ['lu.passport', \Stdnum\LU\Passport::class, 'LU', 'A00000', 'A0000X', \Stdnum\LU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LuPassportType::class],
    'LU historical seven' => ['lu.passport', \Stdnum\LU\Passport::class, 'LU', '0000000', '000000X', \Stdnum\LU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LuPassportType::class],
    'SI historical PB' => ['si.passport', \Stdnum\SI\Passport::class, 'SI', 'PB0000000', 'PB000000X', \Stdnum\SI\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SiPassportType::class],
    'SI historical PL' => ['si.passport', \Stdnum\SI\Passport::class, 'SI', 'PL0000000', 'PL000000X', \Stdnum\SI\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SiPassportType::class],
    'US' => ['us.passport', UsPassport::class, 'US', 'E00007734', 'E0000773X', UsPassportFormat::class, UsPassportType::class],
    'GB' => ['gb.passport', GbPassport::class, 'GB', '000123456', '00012345X', GbPassportFormat::class, GbPassportType::class],
    // DGP teaching illustration and independent eight-digit lexical construction.
    'RO nine digits' => ['ro.passport', \Stdnum\RO\Passport::class, 'RO', '050000028', '05000002X', \Stdnum\RO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\RoPassportType::class],
    'RO eight digits' => ['ro.passport', \Stdnum\RO\Passport::class, 'RO', '00000000', '0000000X', \Stdnum\RO\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\RoPassportType::class],
    'CA' => ['ca.passport', \Stdnum\CA\Passport::class, 'CA', 'A000000BC', 'A000000B0', \Stdnum\CA\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CaPassportType::class],
    'DE' => ['de.passport', \Stdnum\DE\Passport::class, 'DE', 'C01X0006H', 'C01O0006H', \Stdnum\DE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\DePassportType::class],
    'AU' => ['au.passport', \Stdnum\AU\Passport::class, 'AU', 'PA1234567', 'PA123456X', \Stdnum\AU\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\AuPassportType::class],
    'BR' => ['br.passport', \Stdnum\BR\Passport::class, 'BR', 'AA000000', 'AA00000X', \Stdnum\BR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BrPassportType::class],
    'JP' => ['jp.passport', \Stdnum\JP\Passport::class, 'JP', 'AA0000000', 'AA000000X', \Stdnum\JP\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\JpPassportType::class],
    'FR' => ['fr.passport', \Stdnum\FR\Passport::class, 'FR', '00AB00000', '00AB0000X', \Stdnum\FR\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\FrPassportType::class],
    'IT' => ['it.passport', \Stdnum\IT\Passport::class, 'IT', 'YA0000000', 'YA000000X', \Stdnum\IT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\ItPassportType::class],
    'NL historical zero' => ['nl.passport', \Stdnum\NL\Passport::class, 'NL', 'NA0000000', 'NA000000O', \Stdnum\NL\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\NlPassportType::class],
    'NL current subset' => ['nl.passport', \Stdnum\NL\Passport::class, 'NL', 'NA1111111', 'NA111111O', \Stdnum\NL\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\NlPassportType::class],
    'IE FAQ book' => ['ie.passport', \Stdnum\IE\Passport::class, 'IE', 'PA0000000', 'PA000000X', \Stdnum\IE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\IePassportType::class],
    'IE historical book' => ['ie.passport', \Stdnum\IE\Passport::class, 'IE', 'S000000', 'S00000X', \Stdnum\IE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\IePassportType::class],
    'PL' => ['pl.passport', \Stdnum\PL\Passport::class, 'PL', 'AA0000000', 'AA000000X', \Stdnum\PL\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PlPassportType::class],
    'ES three-letter ordinary' => ['es.passport', \Stdnum\ES\Passport::class, 'ES', 'AAA000000', 'AAA00000X', \Stdnum\ES\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\EsPassportType::class],
    'ES historical single' => ['es.passport', \Stdnum\ES\Passport::class, 'ES', 'A000000', 'A00000X', \Stdnum\ES\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\EsPassportType::class],
    'FI current' => ['fi.passport', \Stdnum\FI\Passport::class, 'FI', 'AA0000000', 'AA000000X', \Stdnum\FI\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\FiPassportType::class],
    'LT decimal' => ['lt.passport', \Stdnum\LT\Passport::class, 'LT', '00123456', '0012345X', \Stdnum\LT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\LtPassportType::class],
    'CY historical E' => ['cy.passport', \Stdnum\CY\Passport::class, 'CY', 'E000000', 'E00000X', \Stdnum\CY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CyPassportType::class],
    'CY historical J' => ['cy.passport', \Stdnum\CY\Passport::class, 'CY', 'J000000', 'J00000X', \Stdnum\CY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CyPassportType::class],
    'CY biometric K' => ['cy.passport', \Stdnum\CY\Passport::class, 'CY', 'K00000000', 'K0000000X', \Stdnum\CY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CyPassportType::class],
    'CY biometric L' => ['cy.passport', \Stdnum\CY\Passport::class, 'CY', 'L00000000', 'L0000000X', \Stdnum\CY\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\CyPassportType::class],
    'PT current' => ['pt.passport', \Stdnum\PT\Passport::class, 'PT', 'AA000000', 'AA00000X', \Stdnum\PT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PtPassportType::class],
    'PT historical' => ['pt.passport', \Stdnum\PT\Passport::class, 'PT', 'A000000', 'A00000X', \Stdnum\PT\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\PtPassportType::class],
    'BE historical six' => ['be.passport', \Stdnum\BE\Passport::class, 'BE', 'AA000000', 'AA00000X', \Stdnum\BE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BePassportType::class],
    'BE seven' => ['be.passport', \Stdnum\BE\Passport::class, 'BE', 'AA0000000', 'AA000000X', \Stdnum\BE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\BePassportType::class],
    'EE current citizen' => ['ee.passport', \Stdnum\EE\Passport::class, 'EE', 'KG0000000', 'KG000000X', \Stdnum\EE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\EePassportType::class],
    'SE historical decimal' => ['se.passport', \Stdnum\SE\Passport::class, 'SE', '00000000', '0000000<', \Stdnum\SE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SePassportType::class],
    'SE current lexical' => ['se.passport', \Stdnum\SE\Passport::class, 'SE', 'XA0000001', 'XA000000<', \Stdnum\SE\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\SePassportType::class],
    'DK qualified historical' => ['dk.passport', \Stdnum\DK\Passport::class, 'DK', '000123456', '00012345X', \Stdnum\DK\PassportFormat::class, \Stdnum\Doctrine\Types\Generated\DkPassportType::class],
]);

it('exposes national passports through their country and Document Person facets only', function (string $id, string $class, string $iso): void {
    expect(class_exists($class))->toBeTrue();
    $entry = Registry::resolve($id);
    expect($entry['class'])->toBe($class)->and($entry['iso'])->toBe($iso)
        ->and(Registry::resolve($class))->toBe($entry)->and(Registry::idFor($class))->toBe($id)
        ->and($entry['kind'])->toBe('document')->and(Registry::kindsOf($entry))->toBe(['document', 'person'])
        ->and(is_a($class, SensitiveIdentifier::class, true))->toBeTrue()
        ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
        ->and(array_column(Scope::country(Iso::from($iso))->resolve(), 'id'))->toContain($id)
        ->and(array_column(Scope::global()->resolve(), 'id'))->not->toContain($id);
    foreach (Kind::cases() as $kind) {
        expect(in_array($id, array_column(Scope::kind($kind)->resolve(), 'id'), true))
            ->toBe(in_array($kind->value, ['document', 'person'], true));
    }
    expect(array_column(Registry::all(), 'class'))->not->toContain(Td3::class);
})->with('national passports');

it('requires explicit national identity and masks the codec presenter and detection result', function (string $id, string $class, string $iso, string $raw, string $invalid, string $format): void {
    expect(class_exists($class))->toBeTrue();
    $passport = (new IdentifierCodec($id))->parse($raw);
    $presenter = new IdentifierPresenter();
    $masked = str_repeat('*', strlen($raw));
    expect($passport)->toBeInstanceOf($class)->and($passport->compact())->toBe($raw)
        ->and($presenter->present($passport, 'masked'))->toBe($masked)
        ->and($presenter->present($passport, 'canonical'))->toBe($raw)
        ->and($presenter->present($passport, $format::Raw))->toBe($raw)
        ->and($presenter->metadata($passport, ['type', 'iso', 'kinds']))->toBe([
            'type' => $id, 'iso' => $iso, 'kinds' => ['document', 'person'],
        ]);
    $list = (new Detector())->detect($raw, Scope::kind(Kind::Document));
    $candidate = array_column($list->all(), null, 'id')[$class];
    expect($candidate->kind)->toBe(Kind::Document)->and($candidate->kinds)->toBe([Kind::Document, Kind::Person])
        ->and($candidate->corroborations)->toBe([])->and($candidate->confidence())->toBe(0)
        ->and(json_encode($candidate, JSON_THROW_ON_ERROR))->toContain($raw);
})->with('national passports');

it('retains separate national object identity when the same nine digits satisfy both grammars', function (): void {
    expect(class_exists(UsPassport::class))->toBeTrue()->and(class_exists(GbPassport::class))->toBeTrue();
    foreach ([['us.passport', GbPassport::parse('000123456')], ['gb.passport', UsPassport::parse('000123456')]] as [$id, $other]) {
        try {
            (new IdentifierCodec($id))->parse($other);
            test()->fail('National selection must preserve the selected passport scheme.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain('000123456');
        }
    }
});

it('validates passports through existing Laravel and Symfony rules without retaining rejected input', function (string $id, string $class, string $iso, string $raw, string $invalid): void {
    expect(class_exists($class))->toBeTrue();
    $passport = $class::parse($raw);
    $rule = IdentifierRule::for($id);
    expect($rule->failureCode($raw))->toBeNull()->and($rule->failureCode($passport))->toBeNull()
        ->and($rule->failureCode($invalid))->toBe('invalid_format')->and($rule->failureCode(123456789))->toBe('invalid_type');
    $validator = Validation::createValidator();
    $constraint = new Identifier(type: $id);
    expect($validator->validate($raw, $constraint))->toHaveCount(0)
        ->and($validator->validate($passport, $constraint))->toHaveCount(0);
    $violations = $validator->validate($invalid, $constraint);
    expect($violations)->toHaveCount(1)->and($violations[0]->getCode())->toBe('invalid_format')
        ->and($violations[0]->getInvalidValue())->toBeNull()->and($violations[0]->getCause())->toBeNull()
        ->and((string) $violations[0]->getMessage())->not->toContain($invalid);
})->with('national passports');

it('masks national passports through the existing Serializer with explicit canonical disclosure', function (string $id, string $class, string $iso, string $raw): void {
    expect(class_exists($class))->toBeTrue();
    $passport = $class::parse($raw);
    $masked = str_repeat('*', strlen($raw));
    $normalizer = new IdentifierNormalizer();
    expect($normalizer->normalize($passport, context: [IdentifierNormalizer::REPRESENTATION => 'masked']))->toBe($masked)
        ->and($normalizer->normalize($passport, context: [IdentifierNormalizer::REPRESENTATION => 'canonical']))->toBe($raw)
        ->and($normalizer->denormalize($raw, $class)->compact())->toBe($raw);
})->with('national passports');

it('edits and persists national passports through their registered types', function (string $id, string $class, string $iso, string $raw, string $invalid, string $format, string $doctrineType): void {
    $passport = $class::parse($raw);
    foreach ([null, $format::Raw] as $representation) {
        $transformer = new IdentifierToStringTransformer($id, format: $representation);
        expect($transformer->transform($passport))->toBe($raw)
            ->and($transformer->reverseTransform($raw)->compact())->toBe($raw);
    }
    expect(fn () => new IdentifierToStringTransformer($id, format: $format::Masked))->toThrow(InvalidArgumentException::class);
    $type = new $doctrineType();
    $platform = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->getDatabasePlatform();
    expect($type->convertToDatabaseValue($passport, $platform))->toBe($raw)
        ->and($type->convertToPHPValue($raw, $platform))->toBeInstanceOf($class)
        ->and(fn () => $type->convertToPHPValue($invalid, $platform))->toThrow(IdentifierConversionException::class);
})->with('national passports');

it('keeps TD3 parsing separate from explicitly selected national number checks', function (): void {
    expect(class_exists(UsPassport::class))->toBeTrue()->and(class_exists(GbPassport::class))->toBeTrue();
    // Pre-code independent numeric MOD10 oracle: USA document7/composite2;
    // GBR document5/composite6. Remaining controls reuse ICAO's fictional dates.
    foreach ([
        [UsPassport::class, 'PPUSAEXAMPLE<<SYNTHETIC<<<<<<<<<<<<<<<<<<<<<', 'E000077347USA7408122F3404159<<<<<<<<<<<<<<02', 'E00007734'],
        [GbPassport::class, 'PPGBREXAMPLE<<SYNTHETIC<<<<<<<<<<<<<<<<<<<<<', '0001234565GBR7408122F3404159<<<<<<<<<<<<<<06', '000123456'],
    ] as [$class, $line1, $line2, $number]) {
        $mrz = Td3::parse($line1, $line2);
        expect($mrz->getDocumentNumber())->toBe($number)->and($class::isValid($mrz->getDocumentNumber()))->toBeTrue();
    }
    $fictional = Td3::parse('PPUTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<', 'L898902C36UTO7408122F3404159ZE184226B<<<<<16');
    expect($fictional->getDocumentNumber())->toBe('L898902C3')
        ->and(UsPassport::isValid($fictional->getDocumentNumber()))->toBeFalse()
        ->and(GbPassport::isValid($fictional->getDocumentNumber()))->toBeFalse();
});
