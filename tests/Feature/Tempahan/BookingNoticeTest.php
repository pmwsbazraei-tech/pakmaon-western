<?php

namespace Tests\Feature\Tempahan;

use App\Models\OrderForm;

class BookingNoticeTest extends PmwTestCase
{
    public function test_booking_landing_page_shows_important_notice_with_booking_link(): void
    {
        $this->form()->update(['purpose_booking' => true, 'prices_include_sst' => false]);

        $this->get('/p/pak-maon-western')->assertOk()
            ->assertSee('Makluman Penting')
            ->assertSee('dapatkan nombor order')
            ->assertSee('Buat booking dahulu')->assertSee('Teruskan')
            ->assertSee('href="'.OrderForm::BOOKING_URL.'"', false)
            ->assertSee('belum termasuk dengan SST 6%');

        // Ikut tetapan SST landing page supaya tidak bercanggah
        $this->form()->update(['prices_include_sst' => true]);
        $this->get('/p/pak-maon-western')->assertOk()
            ->assertSee('Harga yang dipaparkan sudah termasuk SST 6%')->assertDontSee('belum termasuk dengan SST');
    }

    public function test_purchase_only_landing_page_has_no_notice(): void
    {
        $this->form()->update(['purpose_booking' => false, 'purpose_purchase' => true]);

        $this->get('/p/pak-maon-western')->assertOk()->assertDontSee('Makluman Penting');
    }
}
