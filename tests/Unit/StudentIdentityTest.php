<?php

namespace Tests\Unit;

use App\Models\Student;
use App\Support\StudentIdentity;
use Tests\TestCase;

class StudentIdentityTest extends TestCase
{
    public function test_blank_name_treats_diacritics_and_dashes_as_empty(): void
    {
        $this->assertTrue(StudentIdentity::isBlankName(null));
        $this->assertTrue(StudentIdentity::isBlankName(''));
        $this->assertTrue(StudentIdentity::isBlankName('   '));
        $this->assertTrue(StudentIdentity::isBlankName('-'));
        $this->assertTrue(StudentIdentity::isBlankName('َ'));
        $this->assertFalse(StudentIdentity::isBlankName('عاصم القاضي'));
        $this->assertFalse(StudentIdentity::isBlankName('Asem'));
    }

    public function test_display_name_falls_back_from_arabic_diacritic_to_english(): void
    {
        $student = new Student([
            'full_name_ar' => 'َ',
            'full_name_en' => 'Asem Naser Hamed Ghaben',
            'email' => 'asemalqadi34@gmail.com',
        ]);

        app()->setLocale('ar');

        $this->assertSame('Asem Naser Hamed Ghaben', $student->displayName());
        $this->assertSame('Asem Naser Hamed Ghaben', $student->name);
    }

    public function test_tripartite_name_requires_three_letter_parts(): void
    {
        $this->assertFalse(StudentIdentity::isTripartiteName(null));
        $this->assertFalse(StudentIdentity::isTripartiteName(''));
        $this->assertFalse(StudentIdentity::isTripartiteName('-'));
        $this->assertFalse(StudentIdentity::isTripartiteName('َ'));
        $this->assertFalse(StudentIdentity::isTripartiteName('- - -'));
        $this->assertFalse(StudentIdentity::isTripartiteName('َ َ َ'));
        $this->assertFalse(StudentIdentity::isTripartiteName('عاصم القاضي'));
        $this->assertFalse(StudentIdentity::isTripartiteName('Asem Alqadi'));
        $this->assertTrue(StudentIdentity::isTripartiteName('عاصم ناصر غبن'));
        $this->assertTrue(StudentIdentity::isTripartiteName('Asem Naser Ghaben'));
        $this->assertTrue(StudentIdentity::isTripartiteName('  محمد   علي   أحمد  '));
    }

    public function test_phone_normalization_strips_spaces(): void
    {
        $this->assertSame('0597158835', StudentIdentity::normalizePhone('059 715 8835'));
        $this->assertSame('0597158835', StudentIdentity::normalizePhone("0597\t158835"));
    }
}
