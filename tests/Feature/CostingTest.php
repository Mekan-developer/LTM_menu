<?php

use App\Enums\DishKind;
use App\Enums\SystemRole;
use App\Models\ActionLog;
use App\Models\Dish;
use App\Models\DishIngredient;
use App\Models\Product;
use App\Support\Costing;

beforeEach(function () {
    $this->actingAs(staff(SystemRole::Owner));
});

it('считает себестоимость порции, наценку и долю себестоимости', function () {
    $flour = Product::factory()->create(['unit' => 'kg', 'price' => 2000]);   // 20 TMT/кг
    $potato = Product::factory()->create(['unit' => 'kg', 'price' => 1000]);  // 10 TMT/кг
    $dish = Dish::factory()->create(['price' => 1000]);                        // 10 TMT

    $this->put(route('costing.update', $dish), ['lines' => [
        ['product_id' => $flour->id, 'quantity' => 0.1],   // 100 г → 2 TMT
        ['product_id' => $potato->id, 'quantity' => 0.05], // 50 г → 0,50 TMT
    ]])->assertSessionHasNoErrors();

    $c = Costing::of($dish->fresh()->load('ingredients.product'));

    expect($c['cost'])->toBe(250)
        ->and($c['markup'])->toBe(300.0)
        ->and($c['share'])->toBe(25.0);
});

it('новая цена продукта меняет себестоимость блюд и пишется в журнал', function () {
    $meat = Product::factory()->create(['unit' => 'kg', 'price' => 10000]);
    $dish = Dish::factory()->create(['price' => 5000]);
    DishIngredient::create(['dish_id' => $dish->id, 'product_id' => $meat->id, 'quantity' => 0.2]);

    $this->put(route('costing.products.update', $meat), [
        'name_tm' => $meat->name_tm, 'name_ru' => $meat->name_ru, 'unit' => 'kg', 'price' => '120',
    ])->assertSessionHasNoErrors();

    expect(Costing::of($dish->fresh()->load('ingredients.product'))['cost'])->toBe(2400)
        ->and(ActionLog::where('action', 'product_price_changed')->sole()->payload)
        ->toMatchArray(['old' => 10000, 'new' => 12000]);
});

it('изменение состава пишется в журнал, повторное сохранение того же — нет', function () {
    $salt = Product::factory()->create(['name_ru' => 'Соль']);
    $dish = Dish::factory()->create();
    $lines = ['lines' => [['product_id' => $salt->id, 'quantity' => 0.002]]];

    $this->put(route('costing.update', $dish), $lines)->assertSessionHasNoErrors();
    $this->put(route('costing.update', $dish), $lines)->assertSessionHasNoErrors();

    expect(ActionLog::where('action', 'recipe_changed')->sole()->payload['new'])->toBe(['Соль' => 0.002]);
});

it('у готовой продукции в составе один товар; продукт не повторяется', function () {
    [$a, $b] = Product::factory()->count(2)->create(['unit' => 'pcs']);
    $pepsi = Dish::factory()->create(['kind' => DishKind::Resale]);

    $this->put(route('costing.update', $pepsi), ['lines' => [
        ['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 1],
    ]])->assertSessionHasErrors('lines');

    $dish = Dish::factory()->create();
    $this->put(route('costing.update', $dish), ['lines' => [
        ['product_id' => $a->id, 'quantity' => 1], ['product_id' => $a->id, 'quantity' => 2],
    ]])->assertSessionHasErrors('lines');

    $this->put(route('costing.update', $pepsi), ['lines' => [['product_id' => $a->id, 'quantity' => 1]]])
        ->assertSessionHasNoErrors();
    expect($pepsi->ingredients()->count())->toBe(1);
});

it('продукт из состава блюда удалить нельзя, неиспользуемый — можно', function () {
    $used = Product::factory()->create();
    $free = Product::factory()->create();
    DishIngredient::create(['dish_id' => Dish::factory()->create()->id, 'product_id' => $used->id, 'quantity' => 1]);

    $this->delete(route('costing.products.destroy', $used))->assertSessionHasErrors('product');
    $this->delete(route('costing.products.destroy', $free))->assertSessionHasNoErrors();

    expect(Product::pluck('id')->all())->toBe([$used->id]);
});

it('экраны калькуляции и выгрузка в Excel', function () {
    $p = Product::factory()->create(['price' => 3000]);
    $dish = Dish::factory()->create(['price' => 9000]);
    DishIngredient::create(['dish_id' => $dish->id, 'product_id' => $p->id, 'quantity' => 0.5]);
    Dish::factory()->create(); // без калькуляции

    $this->get(route('costing.index'))
        ->assertInertia(fn ($page) => $page->component('Costing/Index')
            ->has('dishes', 2)
            ->where('dishes.0.cost', 1500)
            ->where('dishes.1.has_recipe', false));

    $this->get(route('costing.edit', $dish))
        ->assertInertia(fn ($page) => $page->component('Costing/Dish')
            ->where('dish.ingredients.0.cost', 1500)
            ->has('products', 1));

    $this->get(route('costing.products.index'))
        ->assertInertia(fn ($page) => $page->where('products.0.dishes_count', 1));

    $this->get(route('costing.export', ['dish' => $dish->id]))->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->get(route('costing.export'))->assertOk();
});

it('без права «Калькуляция» экраны закрыты', function () {
    $this->actingAs(staff(SystemRole::HallAdmin));

    $this->get(route('costing.index'))->assertForbidden();
    $this->get(route('costing.products.index'))->assertForbidden();
});

it('хранит состав с точностью до 0,1 г', function () {
    $saffron = Product::factory()->create(['unit' => 'kg', 'price' => 2_000_000]); // 20 000 TMT/кг
    $dish = Dish::factory()->create();

    $this->put(route('costing.update', $dish), ['lines' => [
        ['product_id' => $saffron->id, 'quantity' => 0.0015], // 1,5 г
    ]])->assertSessionHasNoErrors();

    $this->get(route('costing.edit', $dish))
        ->assertInertia(fn ($page) => $page
            ->where('dish.ingredients.0.quantity', 0.0015)
            ->where('dish.ingredients.0.cost', 3000));
});

it('пока идёт акция, считает наценку и долю и от акционной цены', function () {
    $this->travelTo('2026-12-08 12:00:00');
    $p = Product::factory()->create(['unit' => 'pcs', 'price' => 1000]);
    $onSale = Dish::factory()->create(['price' => 4000, 'sale_price' => 1500]);
    $saleOver = Dish::factory()->create(['price' => 4000, 'sale_price' => 1500, 'sale_until' => '2026-12-07']);
    foreach ([$onSale, $saleOver] as $dish) {
        DishIngredient::create(['dish_id' => $dish->id, 'product_id' => $p->id, 'quantity' => 2]);
    }

    $rows = collect($this->get(route('costing.index'))->viewData('page')['props']['dishes'])->keyBy('id');

    expect($rows[$onSale->id])
        ->markup->toEqual(100)
        ->sale_price->toBe(1500)
        ->sale_markup->toEqual(-25)
        ->sale_share->toEqual(133.3)
        ->and($rows[$saleOver->id])
        ->sale_price->toBeNull()
        ->sale_markup->toBeNull()
        ->sale_share->toBeNull();
});

it('пишет в Excel количество как есть, а не округлённым до десятых', function () {
    $p = Product::factory()->create(['unit' => 'kg', 'price' => 1200]);
    $dish = Dish::factory()->create();
    DishIngredient::create(['dish_id' => $dish->id, 'product_id' => $p->id, 'quantity' => 0.08]);

    $xlsx = $this->get(route('costing.export', ['dish' => $dish->id]))->assertOk()->getContent();

    expect($xlsx)->toContain('<c r="B5"><v>0.08</v></c>');
});

it('два продукта с одним названием завести нельзя, регистр не важен', function () {
    $flour = Product::factory()->create(['name_tm' => 'Un', 'name_ru' => 'Мука']);

    $this->post(route('costing.products.store'), ['name_tm' => 'UN', 'name_ru' => 'Мука высший сорт', 'unit' => 'kg', 'price' => '18'])
        ->assertSessionHasErrors('name_tm');
    $this->post(route('costing.products.store'), ['name_tm' => 'Ak un', 'name_ru' => 'Мука', 'unit' => 'kg', 'price' => '18'])
        ->assertSessionHasErrors('name_ru');
    // Свои же названия при правке — не дубль.
    $this->put(route('costing.products.update', $flour), ['name_tm' => 'Un', 'name_ru' => 'Мука', 'unit' => 'kg', 'price' => '20'])
        ->assertSessionHasNoErrors();

    expect(Product::count())->toBe(1);
});

it('единицу продукта из рецептов не сменить, у неиспользуемого — можно', function () {
    $egg = Product::factory()->create(['unit' => 'kg']);
    DishIngredient::create(['dish_id' => Dish::factory()->create()->id, 'product_id' => $egg->id, 'quantity' => 0.2]);
    $fresh = Product::factory()->create(['unit' => 'kg']);
    $asPieces = fn (Product $p) => ['name_tm' => $p->name_tm, 'name_ru' => $p->name_ru, 'unit' => 'pcs', 'price' => '2'];

    $this->put(route('costing.products.update', $egg), $asPieces($egg))->assertSessionHasErrors('unit');
    $this->put(route('costing.products.update', $fresh), $asPieces($fresh))->assertSessionHasNoErrors();

    expect($egg->fresh()->unit->value)->toBe('kg')
        ->and($fresh->fresh()->unit->value)->toBe('pcs');
});
