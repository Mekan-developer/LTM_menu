<?php

use App\Enums\SystemRole;
use App\Jobs\ConvertDishPhotoToWebp;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->actingAs(staff(SystemRole::Owner));
});

/** @return array<string, mixed> */
function photoForm(Dish|Category $from, array $override = []): array
{
    return [
        'category_id' => $from instanceof Dish ? $from->category_id : $from->id,
        'name_tm' => 'Nahar', 'name_ru' => 'Блюдо', 'kind' => 'made', 'price' => '50', 'station' => 'kitchen',
        'is_active' => true, ...$override,
    ];
}

/** @return list<UploadedFile> */
function images(int $count): array
{
    return array_map(fn (int $n) => UploadedFile::fake()->image("photo{$n}.jpg", 60, 40), range(1, $count));
}

/** Блюдо с уже сохранёнными фото: файлы лежат на диске. */
function dishWithPhotos(int $count): Dish
{
    $dish = Dish::factory()->create();

    foreach (range(0, $count - 1) as $sort) {
        $photo = DishPhoto::factory()->for($dish)->create(['sort' => $sort]);
        Storage::disk('public')->put($photo->path, 'webp');
        Storage::disk('public')->put($photo->thumb_path, 'webp');
    }

    return $dish;
}

it('сохраняет новое блюдо с десятью фото и конвертирует их в WebP', function () {
    $category = Category::factory()->create();

    $this->post(route('menu.dishes.store'), photoForm($category, ['photos' => images(10)]))
        ->assertSessionHasNoErrors()->assertRedirect(route('menu.index'));

    $photos = Dish::query()->sole()->photos;

    expect($photos->pluck('sort')->all())->toBe(range(0, 9))
        ->and($photos->every(fn (DishPhoto $p) => str_ends_with($p->path, '.webp') && str_ends_with($p->thumb_path, '-thumb.webp')))->toBeTrue()
        ->and(Storage::disk('public')->allFiles('dishes'))->toHaveCount(20)
        ->and(Storage::disk('local')->allFiles('dishes/tmp'))->toBe([]);
});

/** @return array{0:int, 1:int, mime:string} ширина, высота и тип сохранённого файла */
function storedImage(?string $path): array
{
    return getimagesizefromstring((string) Storage::disk('public')->get((string) $path));
}

it('делает большое фото до 1200 px и квадратное превью 400×400', function (int $width, int $height, array $large) {
    $category = Category::factory()->create();

    $this->post(route('menu.dishes.store'), photoForm($category, [
        'photos' => [UploadedFile::fake()->image('dish.jpg', $width, $height)],
    ]))->assertSessionHasNoErrors();

    $photo = DishPhoto::query()->sole();

    expect(storedImage($photo->path))->toMatchArray([0 => $large[0], 1 => $large[1], 'mime' => 'image/webp'])
        ->and(storedImage($photo->thumb_path))->toMatchArray([0 => 400, 1 => 400, 'mime' => 'image/webp']);
})->with([
    'широкое' => [3000, 2000, [1200, 800]],
    'высокое' => [800, 1600, [600, 1200]],
]);

it('не растягивает маленький снимок', function () {
    $category = Category::factory()->create();

    $this->post(route('menu.dishes.store'), photoForm($category, [
        'photos' => [UploadedFile::fake()->image('small.png', 300, 200)],
    ]))->assertSessionHasNoErrors();

    $photo = DishPhoto::query()->sole();

    expect(storedImage($photo->path))->toMatchArray([0 => 300, 1 => 200])
        ->and(storedImage($photo->thumb_path))->toMatchArray([0 => 200, 1 => 200]);
});

it('не принимает больше десяти фото при создании', function () {
    $this->post(route('menu.dishes.store'), photoForm(Category::factory()->create(), ['photos' => images(11)]))
        ->assertSessionHasErrors('photos');

    expect(Dish::query()->count())->toBe(0)->and(DishPhoto::query()->count())->toBe(0);
});

it('считает вместе сохранённые и новые фото', function () {
    $dish = dishWithPhotos(9);

    $this->put(route('menu.dishes.update', $dish), photoForm($dish, ['photos' => images(2)]))
        ->assertSessionHasErrors(['photos' => 'У блюда может быть не больше 10 фото.']);

    expect($dish->photos()->count())->toBe(9);
});

it('позволяет заменить фото, когда их уже девять', function () {
    $dish = dishWithPhotos(9);
    $removed = $dish->photos()->first();

    $this->put(route('menu.dishes.update', $dish), photoForm($dish, [
        'photos' => images(2), 'removed_photos' => [$removed->id],
    ]))->assertSessionHasNoErrors();

    expect($dish->photos()->count())->toBe(10);
    Storage::disk('public')->assertMissing($removed->path);
});

it('расставляет фото в выбранном порядке, и первое становится главным', function () {
    $dish = dishWithPhotos(2);
    [$first, $second] = $dish->photos()->get();

    $this->put(route('menu.dishes.update', $dish), photoForm($dish, [
        'photos' => images(1),
        'photo_order' => ['new:0', (string) $second->id, (string) $first->id],
    ]))->assertSessionHasNoErrors();

    $ordered = $dish->photos()->get();

    expect($ordered->pluck('id')->slice(1)->values()->all())->toBe([$second->id, $first->id])
        ->and($dish->load('photos')->photoUrl())->toBe($ordered->first()->url());
});

it('не удаляет фото другого блюда', function () {
    $dish = dishWithPhotos(1);
    $foreign = dishWithPhotos(1)->photos()->sole();

    $this->put(route('menu.dishes.update', $dish), photoForm($dish, ['removed_photos' => [$foreign->id]]))
        ->assertSessionHasNoErrors();

    $this->assertModelExists($foreign);
    Storage::disk('public')->assertExists($foreign->path);
});

it('не трогает фото, когда о них ничего не прислали', function () {
    $dish = dishWithPhotos(3);

    $this->put(route('menu.dishes.update', $dish), photoForm($dish))->assertSessionHasNoErrors();

    expect($dish->photos()->count())->toBe(3);
});

it('отклоняет неподходящий файл', function (Closure $file) {
    $this->post(route('menu.dishes.store'), photoForm(Category::factory()->create(), ['photos' => [$file()]]))
        ->assertSessionHasErrors('photos.0');
})->with([
    'не картинка' => [fn () => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')],
    'больше 8 МБ' => [fn () => UploadedFile::fake()->image('big.jpg')->size(8193)],
]);

it('удаляет файлы вместе с блюдом или категорией', function (Closure $delete) {
    $dish = dishWithPhotos(3);

    $delete($dish);

    expect(Storage::disk('public')->allFiles('dishes'))->toBe([])
        ->and(DishPhoto::query()->count())->toBe(0);
})->with([
    'блюдо' => [fn (Dish $dish) => test()->delete(route('menu.dishes.destroy', $dish))],
    'категория' => [fn (Dish $dish) => test()->delete(route('menu.categories.destroy', $dish->category_id))],
]);

it('убирает пустую запись, когда конвертация не удалась', function () {
    $photo = DishPhoto::factory()->create(['path' => null, 'thumb_path' => null]);
    Storage::disk('local')->put('dishes/tmp/broken.jpg', 'not an image');

    (new ConvertDishPhotoToWebp($photo->id, 'dishes/tmp/broken.jpg'))->failed(null);

    $this->assertModelMissing($photo);
    Storage::disk('local')->assertMissing('dishes/tmp/broken.jpg');
});

it('не сохраняет файл фото, удалённого до конвертации', function () {
    Storage::disk('local')->put('dishes/tmp/late.jpg', UploadedFile::fake()->image('late.jpg')->getContent());

    (new ConvertDishPhotoToWebp(999, 'dishes/tmp/late.jpg'))->handle();

    expect(Storage::disk('public')->allFiles())->toBe([]);
    Storage::disk('local')->assertMissing('dishes/tmp/late.jpg');
});

it('показывает приложению только готовые фото полными ссылками, главное — первым', function () {
    $dish = dishWithPhotos(2);
    DishPhoto::factory()->for($dish)->create(['path' => null, 'thumb_path' => null, 'sort' => 0]);
    [$first, $second] = $dish->photos()->whereNotNull('path')->get();

    $this->getJson(route('api.menu'))->assertOk()
        ->assertJsonPath('menu.0.dishes.0.photos', [asset($first->url()), asset($second->url())])
        ->assertJsonPath('menu.0.dishes.0.photo_url', asset($first->url()))
        ->assertJsonPath('menu.0.dishes.0.photo_thumbs', [asset($first->thumbUrl()), asset($second->thumbUrl())])
        ->assertJsonPath('menu.0.dishes.0.photo_thumb_url', asset($first->thumbUrl()));

    expect(asset($first->url()))->toStartWith('http')
        ->and($first->thumbUrl())->toEndWith('-thumb.webp');
});

it('вместо превью старого фото отдаёт большое', function () {
    $photo = DishPhoto::factory()->withoutThumb()->create();

    $this->getJson(route('api.menu'))->assertOk()
        ->assertJsonPath('menu.0.dishes.0.photo_thumb_url', asset($photo->url()));
});

it('делает превью для старых фото командой', function () {
    $legacy = DishPhoto::factory()->withoutThumb()->create();
    Storage::disk('public')->put($legacy->path, UploadedFile::fake()->image('old.jpg', 900, 600)->getContent());
    $done = DishPhoto::factory()->create();

    $this->artisan('crm:dish-thumbs')->assertSuccessful();

    expect($legacy->refresh()->thumb_path)->toEndWith('-thumb.webp')
        ->and(storedImage($legacy->thumb_path))->toMatchArray([0 => 400, 1 => 400, 'mime' => 'image/webp'])
        ->and($done->refresh()->thumb_path)->toBe($done->getOriginal('thumb_path'));
});

it('пропускает старое фото, файла которого нет', function () {
    $missing = DishPhoto::factory()->withoutThumb()->create();

    $this->artisan('crm:dish-thumbs')->assertSuccessful();

    expect($missing->refresh()->thumb_path)->toBeNull();
});

it('отдаёт приложению блюдо без фото с пустым списком', function () {
    Dish::factory()->create();

    $this->getJson(route('api.menu'))
        ->assertJsonPath('menu.0.dishes.0.photo_url', null)
        ->assertJsonPath('menu.0.dishes.0.photos', []);
});

it('при обновлении базы переносит прежнее фото в список и возвращает при откате', function () {
    $dish = Dish::factory()->create();
    $migration = require database_path('migrations/2026_12_01_150000_create_dish_photos_table.php');

    $migration->down();
    DB::table('dishes')->where('id', $dish->id)->update(['photo_path' => 'dishes/old.webp']);
    $migration->up();

    expect($dish->photos()->sole()->path)->toBe('dishes/old.webp');

    $migration->down();
    expect(DB::table('dishes')->where('id', $dish->id)->value('photo_path'))->toBe('dishes/old.webp');
    $migration->up();
});
