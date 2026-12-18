<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_chemist_records_a_loss_once_and_the_panel_reconciles(): void
    {
        $product = Product::factory()->create(['stock' => 100]);
        $base = "/inventory/locations/{$product->id}";
        $this->actingAs(User::factory()->bodeguero()->create())->post($base.'/transfer', [
            'origin' => 'display', 'quantity' => 80,
        ])->assertSessionHasNoErrors();
        $data = ['origin' => 'warehouse', 'quantity' => 2, 'reason' => 'Caja dañada', 'operation' => fake()->uuid()];
        $this->actingAs(User::factory()->tecnico()->create())->post($base.'/loss', $data)->assertForbidden();
        $this->actingAs(User::factory()->quimico()->create())->post($base.'/loss', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($base.'/loss', $data);
        self::assertSame(98, $product->fresh()->stock);
        $this->get('/inventory/locations')->assertOk()->assertSee('Caja dañada');
        $this->get('/admin/reportes/movimientos')->assertOk()->assertSee('Caja dañada')->assertSee('Traspaso');
        $this->get('/admin/reportes/movimientos?export=1')->assertOk()->assertSee('Caja dañada');
        $this->get('/admin/reportes/movimientos?from=2020-01-01&to=2020-01-01')->assertOk()->assertDontSee('Caja dañada');
        $this->actingAs(User::factory()->admin()->create())->get('/panel/admin')->assertOk()
            ->assertSeeInOrder(['Bodega', '78', 'Vitrina', '20', 'Mermas de hoy', '2']);
    }

    public function test_report_menu_and_access_follow_roles(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get('/panel/tecnico')->assertSee('/admin/reportes/arqueo')->assertDontSee('/admin/reportes/movimientos');
        foreach (['movimientos', 'vencimientos'] as $report) {
            $this->get('/admin/reportes/'.$report.'?export=1')->assertForbidden();
        }
        $this->actingAs(User::factory()->admin()->create())->get('/panel/admin')->assertSee('/admin/reportes/vencimientos');
    }

    public function test_admin_classifies_and_warehouse_filters_by_commercial_category(): void
    {
        $product = Product::factory()->controlled()->create();
        Product::factory()->create(['name' => 'Jabón']);
        $url = "/inventory/locations/{$product->id}/category";
        $this->actingAs(User::factory()->admin()->create())->post($url, ['category' => 'Analgésicos'])->assertRedirect();
        $this->actingAs(User::factory()->bodeguero()->create())->post($url, ['category' => 'Otro'])->assertForbidden();
        $this->get('/inventory/locations?category=Analgésicos')->assertOk()->assertSee($product->name)->assertDontSee('Jabón');
        self::assertSame('controlled', $product->refresh()->sale_category->value);
    }
}
