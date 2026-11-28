<?php

namespace Tests\Feature;

use App\Http\Controllers\ResultController;
use App\Models\Subject;
use Tests\TestCase;

class SubjectNameTranslationTest extends TestCase
{
    /**
     * 1. Verify 'ধর্ম শিক্ষা' (with single/double/NBSP spaces) and related religious studies variants
     * translate cleanly across full marksheet, short tabulation, and Subject model accessor.
     */
    public function test_religious_studies_and_space_variants_translate_to_clean_english(): void
    {
        $cases = [
            ['ধর্ম শিক্ষা', 'Religious Studies', 'Religious Studies', 'Religious Studies'],
            ["  ধর্ম   শিক্ষা  ", 'Religious Studies', 'Religious Studies', 'Religious Studies'],
            ["ধর্ম\xc2\xa0শিক্ষা", 'Religious Studies', 'Religious Studies', 'Religious Studies'],
            ['ধর্মশিক্ষা', 'Religious Studies', 'Religious Studies', 'Religion'],
            ['ধর্ম ও নৈতিক শিক্ষা', 'Religious & Moral Studies', 'Religious Studies', 'Religious & Moral Studies'],
            ['আরবী / ধর্ম শিক্ষা', 'Arabic & Islamic Studies', 'Arabic / Islamic', 'Arabic & Religion'],
            ['আরবি / ধর্ম শিক্ষা', 'Arabic & Islamic Studies', 'Arabic / Islamic', 'Arabic & Religion'],
            ['আরবী / ধর্মশিক্ষা', 'Arabic & Islamic Studies', 'Arabic / Islamic', 'Arabic & Religion'],
            ['আরবি / ধর্মশিক্ষা', 'Arabic & Islamic Studies', 'Arabic / Islamic', 'Arabic & Religion'],
            ["আরবী  /  ধর্ম  শিক্ষা", 'Arabic & Islamic Studies', 'Arabic / Islamic', 'Arabic & Religion'],
        ];

        foreach ($cases as [$raw, $expectedFull, $expectedShort, $expectedModel]) {
            $this->assertSame($expectedFull, ResultController::formatSubjectName($raw, false), "Full mismatch for '{$raw}'");
            $this->assertSame($expectedShort, ResultController::formatSubjectName($raw, true), "Short mismatch for '{$raw}'");

            $subject = new Subject(['subject_name' => $raw]);
            $this->assertSame($expectedModel, $subject->translated_name, "Model mismatch for '{$raw}'");
        }
    }

    /**
     * 2. Verify decomposed Bengali nukta bytes (U+09BC = \xe0\xa6\xbc) normalize cleanly to
     * precomposed য় (U+09DF), ড় (U+09DC), ঢ় (U+09DD) in both ResultController and Subject.
     */
    public function test_decomposed_bengali_nukta_bytes_normalize_cleanly(): void
    {
        // Decomposed য + ় (U+09AF + U+09BC = E0A6AF E0A6BC)
        $decomposedBgs = "বাংলাদেশ ও বিশ্বপরিচ\xe0\xa6\xaf\xe0\xa6\xbc";
        $decomposedBangla2 = "বাংলা ২\xe0\xa6\xaf\xe0\xa6\xbc পত্র";
        $decomposedChem = "রসা\xe0\xa6\xaf\xe0\xa6\xbcন / অর্থনীতি";

        $this->assertSame('Bangladesh & Global Studies', ResultController::formatSubjectName($decomposedBgs, false));
        $this->assertSame('BGS', ResultController::formatSubjectName($decomposedBgs, true));
        $this->assertSame('Bangladesh & Global Studies', (new Subject(['subject_name' => $decomposedBgs]))->translated_name);

        $this->assertSame('Bangla 2nd Paper', ResultController::formatSubjectName($decomposedBangla2, false));
        $this->assertSame('Bangla 2nd Paper', ResultController::formatSubjectName($decomposedBangla2, true));
        $this->assertSame('Bangla 2nd Paper', (new Subject(['subject_name' => $decomposedBangla2]))->translated_name);

        $this->assertSame('Chemistry / Economics', ResultController::formatSubjectName($decomposedChem, false));
        $this->assertSame('Chemistry / Econ', ResultController::formatSubjectName($decomposedChem, true));
        $this->assertSame('Chemistry / Economics', (new Subject(['subject_name' => $decomposedChem]))->translated_name);

        // Verify ড + ় (\xe0\xa6\xa1\xe0\xa6\xbc -> ড় \xe0\xa7\x9c) and ঢ + ় (\xe0\xa6\xa2\xe0\xa6\xbc -> ঢ় \xe0\xa7\x9d)
        $decomposedRra = "গা\xe0\xa6\xa1\xe0\xa6\xbcী";
        $precomposedRra = "গা\xe0\xa7\x9cী";
        $this->assertSame($precomposedRra, ResultController::formatSubjectName($decomposedRra, false));
        $this->assertSame($precomposedRra, (new Subject(['subject_name' => $decomposedRra]))->translated_name);

        $decomposedRhha = "আষা\xe0\xa6\xa2\xe0\xa6\xbc";
        $precomposedRhha = "আষা\xe0\xa7\x9d";
        $this->assertSame($precomposedRhha, ResultController::formatSubjectName($decomposedRhha, false));
        $this->assertSame($precomposedRhha, (new Subject(['subject_name' => $decomposedRhha]))->translated_name);
    }

    /**
     * 3. Verify all 25 distinct subject strings in the MACS School curriculum produce 100% pure
     * printable ASCII English with zero remaining Bengali Unicode codepoints (zero DomPDF tofu).
     */
    public function test_all_25_distinct_curriculum_subjects_translate_to_pure_ascii_with_zero_bengali_leaks(): void
    {
        $curriculumSubjects = [
            'বাংলা',
            'ইংরেজী',
            'গণিত',
            'সাধারণ জ্ঞান',
            'আরবী / ধর্মশিক্ষা',
            'ড্রইং',
            'শারীরিক শিক্ষা',
            'S.B.A',
            'সমাজ',
            'বাংলাদেশ ও বিশ্বপরিচয়',
            'বিজ্ঞান',
            'ধর্ম শিক্ষা',
            'বাংলা ১ম পত্র',
            'বাংলা ২য় পত্র',
            'ইংরেজী ১ম পত্র',
            'ইংরেজী ২য় পত্র',
            "বাংলাদেশ ও বিশ্বপরিচ\xe0\xa6\xaf\xe0\xa6\xbc", // decomposed Class 6 & 8 variant
            'তথ্য ও যোগাযোগ প্রযুক্তি',
            'কৃষি শিক্ষা',
            'সাধারণ গণিত',
            'জীব বিজ্ঞান / ভূগোল',
            'রসায়ন / অর্থনীতি',
            'পদার্থ / ইতিহাস',
            'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান',
            'উচ্চতর গণিত / কৃষি শিক্ষা',
        ];

        $this->assertCount(25, $curriculumSubjects);

        foreach ($curriculumSubjects as $raw) {
            $full = ResultController::formatSubjectName($raw, false);
            $short = ResultController::formatSubjectName($raw, true);
            $model = (new Subject(['subject_name' => $raw]))->translated_name;

            foreach (['full' => $full, 'short' => $short, 'model' => $model] as $mode => $out) {
                $this->assertMatchesRegularExpression(
                    '/^[\x20-\x7E]+$/',
                    $out,
                    "Non-ASCII character leaked in {$mode} output for '{$raw}': got '{$out}'"
                );
                $this->assertDoesNotMatchRegularExpression(
                    '/[\x{0980}-\x{09FF}]/u',
                    $out,
                    "Bengali codepoint leaked in {$mode} output for '{$raw}': got '{$out}'"
                );
            }
        }

        // Preserve existing Class 9/10 BGS/Science labels intact (no layout wrap surprise)
        $this->assertSame(
            'Bangladesh & Global Studies',
            ResultController::formatSubjectName('বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান', false)
        );
        $this->assertSame(
            'BGS / Science',
            ResultController::formatSubjectName('বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান', true)
        );
    }
}
