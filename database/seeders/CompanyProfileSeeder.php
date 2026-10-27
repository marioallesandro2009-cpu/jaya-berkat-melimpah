<?php

namespace Database\Seeders;

use App\Models\Certification;
use App\Models\Contracts\HasTranslatableFields;
use App\Models\Leader;
use App\Models\PageSection;
use App\Models\SiteSetting;
use App\Models\TimelineItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * The company's real profile, replacing the sample rows of CompanySeeder: leadership, the history timeline and the
 * contact details. Safe to run again, also in production (deploy.sh does):
 *
 *  - leaders and timeline: the sample rows (still flagged "Contoh") are replaced, once; real rows already there
 *    (or edited in the admin) are never touched;
 *  - the history lead text is only filled when it is empty;
 *  - the phone and WhatsApp number are only changed while they still hold the old sample number (or are empty),
 *    the office address while it is empty or still the sample one, and the contact person only while it is empty:
 *    a value typed in the admin is kept.
 */
class CompanyProfileSeeder extends Seeder
{
    private const SAMPLE_PHONE = '+62 21 5551 2345';

    private const PHONE = '+62 878-8822-3095';

    private const SAMPLE_ADDRESS = 'Jl. Perikanan Raya No. 10
Jakarta Utara 14440, Indonesia';

    /** The registered office, written formally: the district of the Muara Baru fishing port, North Jakarta. */
    private const ADDRESS = 'Muara Baru, Penjaringan
Jakarta Utara 14440
DKI Jakarta, Indonesia';

    private const PERSON = 'Herwin Trisaputra';

    public function run(): void
    {
        $this->leaders();
        $this->history();
        $this->certifications();
        $this->contact();
    }

    /** The company holds no certification yet: the sample ones (HACCP, ISO, Halal) go, and the section hides itself until one is added in the admin. */
    private function certifications(): void
    {
        Certification::query()->where('is_sample', true)->get()->each->delete();
    }

    private function leaders(): void
    {
        if (Leader::query()->where('name', 'Robert Bunardi')->exists()) {
            return;
        }

        // a real or edited leader is already there: do not mix sample names with it
        if (Leader::query()->where('is_sample', false)->exists()) {
            return;
        }

        Leader::query()->where('is_sample', true)->get()->each->delete();

        foreach ([['Robert Bunardi', 'Chairman', 'Chairman'], [self::PERSON, 'Director of Operation', 'Direktur Operasional']] as $i => [$name, $roleEn, $roleId]) {
            $leader = Leader::query()->create(['name' => $name, 'role' => ['en' => $roleEn, 'id' => $roleId], 'is_sample' => false, 'sort_order' => $i + 1, 'is_active' => true]);
            $this->reviewed($leader, ['role']);
        }
    }

    private function history(): void
    {
        $section = PageSection::query()->where('key', 'company_history')->first();

        if ($section && $section->translation('body', 'en') === null) {
            $section->update(['body' => [
                'en' => 'A handful of fishermen and one holding facility in Jakarta became a company built for the global seafood trade. Here is how.',
                'id' => 'Segelintir nelayan dan satu fasilitas penampungan di Jakarta menjadi perusahaan yang dibangun untuk perdagangan seafood global. Begini ceritanya.',
            ]]);
            $this->reviewed($section, ['body']);
        }

        if (TimelineItem::query()->where('year_label->en', '2018')->exists() || TimelineItem::query()->where('is_sample', false)->exists()) {
            return;
        }

        TimelineItem::query()->where('is_sample', true)->get()->each->delete();

        $rows = [
            ['2018', 'Where It Began', 'Awal Mula',
                'We started in Jakarta with a network, not a pond. Indonesian waters already produce some of the finest mud crab in the world — what the trade lacked was someone who could bring it in consistently, handle it properly, and stand behind what arrived. So we built relationships with fishermen working the mangrove estuaries, and a facility in Jakarta where their catch could be rested, graded and conditioned before it went out. From there we supplied restaurants, distributors and markets across Greater Jakarta.',
                'Kami memulai di Jakarta dengan jaringan, bukan tambak. Perairan Indonesia sudah menghasilkan kepiting bakau terbaik di dunia — yang belum ada di pasar adalah pihak yang mampu mendatangkannya secara konsisten, menanganinya dengan benar, dan bertanggung jawab atas apa yang tiba. Maka kami membangun hubungan dengan nelayan di muara hutan bakau, dan sebuah fasilitas di Jakarta tempat hasil tangkapan mereka diistirahatkan, disortir, dan dikondisikan sebelum dikirim. Dari sana kami memasok restoran, distributor, dan pasar di seluruh Jabodetabek.'],
            ['2023', 'Beyond the Crab', 'Melampaui Kepiting',
                'Demand outgrew a single species. We extended into premium fresh fish, beginning with grouper — prized across Asia for its firm texture and clean flavour — landed by the same kind of partnerships we had built around crab. In the same period our first export shipments left Indonesia, carrying our standards to buyers abroad.',
                'Permintaan tumbuh melampaui satu jenis. Kami memperluas ke ikan segar premium, dimulai dari kerapu — digemari di seluruh Asia karena teksturnya yang padat dan rasanya yang bersih — yang didaratkan lewat kemitraan serupa dengan yang kami bangun untuk kepiting. Pada periode yang sama, pengiriman ekspor pertama kami meninggalkan Indonesia, membawa standar kami kepada pembeli di luar negeri.'],
            ['2026', 'PT Jaya Berkat Melimpah', 'PT Jaya Berkat Melimpah',
                'What began as a handful of fishermen and one holding facility is now a company built for the global seafood trade. Under PT Jaya Berkat Melimpah our purpose is singular: to meet the world\'s demand for Indonesian seafood — reliably, traceably and at scale, without ever losing the people who bring it in.',
                'Yang bermula dari segelintir nelayan dan satu fasilitas penampungan kini menjadi perusahaan yang dibangun untuk perdagangan seafood global. Di bawah PT Jaya Berkat Melimpah, tujuan kami satu: memenuhi permintaan dunia akan seafood Indonesia — secara andal, dapat ditelusuri, dan dalam skala besar, tanpa pernah kehilangan orang-orang yang mendatangkannya.'],
        ];

        foreach ($rows as $i => [$year, $titleEn, $titleId, $bodyEn, $bodyId]) {
            $item = TimelineItem::query()->create([
                'year_label' => ['en' => $year, 'id' => $year],
                'title' => ['en' => $titleEn, 'id' => $titleId],
                'body' => ['en' => $bodyEn, 'id' => $bodyId],
                'is_sample' => false,
                'sort_order' => $i + 1,
                'is_active' => true,
            ]);
            $this->reviewed($item, ['year_label', 'title', 'body']);
        }
    }

    private function contact(): void
    {
        $settings = SiteSetting::query()->oldest('id')->first();

        if (! $settings) {
            return;
        }

        $changes = [];

        foreach (['phone', 'whatsapp_number'] as $field) {
            if (blank($settings->{$field}) || $settings->{$field} === self::SAMPLE_PHONE) {
                $changes[$field] = self::PHONE;
            }
        }

        // the address: only while it is empty or still the sample one (line endings from the admin form do not matter)
        $current = trim(str_replace('', '', (string) $settings->address));
        if ($current === '' || $current === self::SAMPLE_ADDRESS) {
            $changes['address'] = self::ADDRESS;
        }

        if (blank($settings->contact_person)) {
            $changes['contact_person'] = self::PERSON;
        }

        if ($changes !== []) {
            $settings->update($changes);
        }
    }

    /** The Indonesian text is written by hand above: mark it as checked so the site shows it. */
    /** @param  list<string>  $fields */
    private function reviewed(Model&HasTranslatableFields $record, array $fields): void
    {
        $status = (array) $record->getAttribute('translation_status');

        foreach ($fields as $field) {
            $status['id'][$field] = HasTranslatableFields::STATE_REVIEWED;
        }

        $record->setAttribute('translation_status', $status);
        $record->save();
    }
}
