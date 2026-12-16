<?php

namespace App\Http\Requests;

use App\Services\Desk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BrandDraft extends FormRequest
{
    public const COUNTRIES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

    // The checkout and register use two decimal places throughout.
    public const CURRENCIES = 'AED AFN ALL AMD ANG AOA ARS AUD AWG AZN BAM BBD BDT BGN BMD BND BOB BRL BSD BTN BWP BYN BZD CAD CDF CHF CNY COP CRC CUP CVE CZK DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GTQ GYD HKD HNL HTG HUF IDR ILS INR IRR JMD KES KGS KHR KYD KZT LAK LBP LKR LRD LSL MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MYR MZN NAD NGN NIO NOK NPR NZD PAB PEN PGK PHP PKR PLN QAR RON RSD RUB SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TOP TRY TTD TWD TZS UAH USD UYU UZS VES WST XCD YER ZAR ZMW';

    public function authorize(): bool
    {
        return Desk::can('brand.manage');
    }

    protected function prepareForValidation(): void
    {
        foreach (['country', 'currency'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => strtoupper($this->input($key))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'base_version' => 'required|integer|min:0',
            'source' => 'nullable|integer|min:1|exists:brand_versions,id',
            'reason' => 'nullable|string|max:180',
            'name' => ['required', 'string', 'max:40', 'not_regex:/[\r\n]/'],
            'accent' => ['bail', 'required', 'regex:/^#[a-f0-9]{6}$/i', function ($attribute, $value, $fail) {
                // Maintain readable dark labels on buttons and a visible focus outline.
                $linear = array_map(function ($byte) {
                    $v = hexdec($byte) / 255;

                    return $v <= 0.04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
                }, str_split(substr($value, 1), 2));
                if (.2126 * $linear[0] + .7152 * $linear[1] + .0722 * $linear[2] < .20) {
                    $fail('Choose a lighter accent so button labels remain readable.');
                }
            }],
            'email' => 'nullable|email|max:180',
            'phone' => 'nullable|string|max:35',
            'social' => 'nullable|url:http,https|max:255',
            'about' => 'required|string|max:2400',
            'policies' => 'required|string|max:5000',
            'pickup' => 'required|string|max:700',
            'delivery' => 'required|string|max:700',
            'footer' => 'nullable|string|max:180',
            'notice' => 'nullable|string|max:130',
            'logo_upload' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2000|dimensions:max_width=4000,max_height=4000',
            'icon_upload' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:800|dimensions:max_width=1024,max_height=1024',
            'remove_logo' => 'sometimes|boolean',
            'remove_icon' => 'sometimes|boolean',
            'hold_minutes' => 'required|integer|between:10,1440',
            'country' => ['required', 'string', Rule::in(explode(' ', self::COUNTRIES))],
            'currency' => ['required', 'string', Rule::in(explode(' ', self::CURRENCIES))],
            'timezone' => 'required|timezone',
            'tax_id' => 'nullable|string|max:70',
            'address_format' => 'required|string|max:140',
            'seo_title' => 'required|string|max:85',
            'seo_description' => 'required|string|max:220',
            'slides' => 'required|array|list|between:1,3',
            'slides.*' => 'required|array:slug,headline,subtitle',
            'slides.*.slug' => 'required|string|alpha_dash:ascii|distinct|max:150',
            'slides.*.headline' => 'required|string|max:45',
            'slides.*.subtitle' => 'required|string|max:90',
        ];
    }
}
