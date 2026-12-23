<?php

namespace Tests\Feature;

use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class UiSharedComponentsTest extends TestCase
{
    public function test_validation_message_is_associated_and_escaped(): void
    {
        $errors = new ViewErrorBag;
        $errors->put('default', new MessageBag(['nombre' => '<script>Corrige el nombre</script>']));
        $this->app['view']->share('errors', $errors);

        $view = $this->blade('<x-ui.input name="nombre" label="Nombre" />');

        $view->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="nombre-error', false)
            ->assertSee('&lt;script&gt;Corrige el nombre&lt;/script&gt;', false)
            ->assertDontSee('<script>', false);
    }

    public function test_remote_selection_renders_value_without_catalog_and_escapes_label(): void
    {
        $this->app['view']->share('errors', new ViewErrorBag);

        $view = $this->blade('<x-ui.combobox name="producto_id" label="Producto" endpoint="/buscar/productos" :selected="$selected" required />', [
            'selected' => ['id' => 3000, 'label' => '<script>Producto</script>'],
        ]);

        $view->assertSee('value="3000"', false)
            ->assertSee('role="combobox"', false)
            ->assertSee('role="listbox"', false)
            ->assertDontSee('<script>Producto</script>', false);
    }

    public function test_stock_state_is_expressed_in_text(): void
    {
        $this->blade('<x-ui.stock-indicator :cantidad="0" :minimo="5" />')->assertSee('Agotado');
        $this->blade('<x-ui.stock-indicator :cantidad="2" :minimo="5" />')->assertSee('Bajo mínimo');
        $this->blade('<x-ui.stock-indicator :cantidad="5" :minimo="5" />')->assertSee('Disponible');
    }

    public function test_select_avoids_block_layout_and_controls_css_uses_unified_focus_and_flex_select(): void
    {
        $this->app['view']->share('errors', new ViewErrorBag);

        $view = $this->blade('<x-ui.select name="categoria_id" label="Categoría" placeholder="Sin categoría" />');

        $view->assertSee('fc-select', false)
            ->assertDontSee('fc-select rounded-2xl block', false);

        $css = file_get_contents(resource_path('css/components/controls.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('box-shadow: 0 0 0 3.5px var(--fc-focus-ring), var(--fc-control-shadow);', $css);
        $this->assertStringContainsString('display: inline-flex;', $css);
        $this->assertStringContainsString('justify-content: space-between;', $css);
        $this->assertStringContainsString('data:image/svg+xml', $css);
    }
}
