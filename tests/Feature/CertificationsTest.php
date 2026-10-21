<?php

use App\Models\Certification;
use App\Support\FrontendData;

beforeEach(fn () => seedSite());

it('shows no certifications until the admin adds a real one', function () {
    expect(Certification::query()->count())->toBe(0);
    $this->get('/company')->assertOk()->assertDontSee('HACCP')->assertDontSee('id="certifications"', false);

    Certification::query()->create(['name' => 'Real Cert', 'status_label' => ['en' => 'Certified', 'id' => 'Bersertifikat'], 'is_sample' => false, 'sort_order' => 1, 'is_active' => true]);
    FrontendData::flush();

    $this->get('/company')->assertOk()->assertSee('Real Cert')->assertSee('id="certifications"', false);
});
