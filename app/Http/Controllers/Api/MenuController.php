<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\Category;
use App\Models\Dish;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class MenuController extends Controller
{
    /**
     * Obtener la información del restaurante y su menú (acepta slug o id)
     */
    public function showMenu($identifier)
    {
        $query = Restaurant::with(['categories.dishes', 'dishes.category']);

        if (is_numeric($identifier)) {$restaurant = $query->where('id',$identifier)->first();
        } else {
            $restaurant = $query->where('slug',$identifier)
                ->where('is_active', true)
                ->first();
        }

        if (!$restaurant) {
            return response()->json([
                'error' => 'Restaurant not found or inactive'
            ], 404);
        }

        $dishes = $restaurant->dishes->map(function ($dish) {
            return [
                'id'            => $dish->id,
                'name'          => $dish->name,
                'description'   => $dish->description,
                'price'         => $dish->price,
                'available'     => (bool) $dish->available,
                'video_url'     => $dish->video_url,
                'gallery_urls' => $dish->gallery_urls ?? [],
                'tags'          => $dish->tags ?? [],
                'category_id'   => $dish->category_id,
                'category_name' => $dish->category ? $dish->category->name : null,
                'category'      => $dish->category ? ($dish->category->slug ?? strtolower($dish->category->name)) : 'all',
            ];
        });

        $globalAndLocalCategories = Category::whereNull('restaurant_id')
            ->orWhere('restaurant_id', $restaurant->id)
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'restaurant_id', 'name', 'slug', 'order']);

            return response()->json([
                'success'    => true,
                'restaurant' => [
                    'id'        => $restaurant->id,
                    'name'      => $restaurant->name,
                    'slug'      => $restaurant->slug,
                    'plan'      => $restaurant->plan,
                    'logo_url'  => $restaurant->logo_url,
                    'is_active' => (bool) $restaurant->is_active,
                ],
                'categories' => $globalAndLocalCategories,
                'dishes'     => $dishes,
            ]);
        }

    /**
     * Listar tags persistentes del restaurante
     */
    public function getRestaurantTags($restaurantId)
    {
        $tags = DB::table('restaurant_tags')
            ->where('restaurant_id', $restaurantId)
            ->orderBy('id', 'asc')
            ->get(['id', 'name']);

        return response()->json([
            'status' => 'success',
            'data'   => $tags,
        ]);
    }

    /**
     * Guardar un nuevo tag persistente para el restaurante
     */
    public function storeRestaurantTag(Request $request,$restaurantId)
    {
        $validated =$request->validate([
            'name' => 'required|string|min:1|max:30',
        ]);

        $cleanName = trim($validated['name']);

        $existing = DB::table('restaurant_tags')
            ->where('restaurant_id', $restaurantId)
            ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
            ->first();

        if ($existing) {
            return response()->json([
                'status' => 'success',
                'data'   => $existing,
            ], 200);
        }

        $id = DB::table('restaurant_tags')->insertGetId([
            'restaurant_id' => $restaurantId,
            'name'          => $cleanName,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'data'   => [
                'id'   => $id,
                'name' => $cleanName,
            ],
        ], 201);
    }

    /**
     * Eliminar un tag guardado del restaurante
     */
    public function destroyRestaurantTag($restaurantId,$tagId)
    {
        DB::table('restaurant_tags')
            ->where('restaurant_id', $restaurantId)
            ->where('id', $tagId)
            ->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Tag removed.',
        ]);
    }

    /**
     * Registrar un nuevo platillo y persistir sus tags en el catálogo del restaurante
     */
    public function storeDish(Request $request,$restaurantId)
    {
        $validated =$request->validate([
            'category_id'   => 'nullable|integer',
            'category_name' => 'nullable|string|max:100',
            'name'          => 'required|string|max:255',
            'description'   => 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'tags'          => 'nullable|array|max:6',
            'tags.*'        => 'string|min:1|max:30',
            'video_url'     => 'nullable|string',
        ]);

        $category = null;
        if (!empty($validated['category_id'])) {
            $category = Category::find($validated['category_id']);
        }

        if (!$category) {$defaultCategories = [
                1 => ['name' => 'Mains', 'slug' => 'mains'],
                2 => ['name' => 'Sides', 'slug' => 'sides'],
                3 => ['name' => 'Drinks', 'slug' => 'drinks'],
                4 => ['name' => 'Desserts', 'slug' => 'desserts'],
            ];

            $catIndex = (int) ($request->input('category_id', 1));$catMeta = $defaultCategories[$catIndex] ?? ['name' => 'Mains', 'slug' => 'mains'];

            $category = Category::firstOrCreate(
                [
                    'restaurant_id' => $restaurantId,
                    'name'          => $catMeta['name'],
                ],
                [
                    'slug' => $catMeta['slug'] . '-' .$restaurantId,
                ]
            );
        }

        $cleanTags = [];
        if (!empty($validated['tags'])) {
            $cleanTags = collect($validated['tags'])
                ->map(function ($tag) {
                    return trim($tag);
                })
                ->filter()
                ->unique()
                ->values()
                ->all();

            // Asegurar que cada tag usado quede guardado en restaurant_tags
            foreach ($cleanTags as $tagName) {$exists = DB::table('restaurant_tags')
                    ->where('restaurant_id', $restaurantId)
                    ->whereRaw('LOWER(name) = ?', [strtolower($tagName)])
                    ->exists();

                if (!$exists) {
                    DB::table('restaurant_tags')->insert([
                        'restaurant_id' => $restaurantId,
                        'name'          => $tagName,
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ]);
                }
            }
        }

        $dish = Dish::create([
            'restaurant_id' => $restaurantId,
            'category_id'   => $category->id,
            'name'          => $validated['name'],
            'description'   => $validated['description'] ?? null,
            'price'         => $validated['price'],
            'available'     => true,
            'tags'          => $cleanTags,
            'video_url'     => $validated['video_url'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Dish created successfully',
            'dish'    => $dish,
        ], 201);
    }

    /**
     * Actualizar un platillo completo (datos, categoría, disponibilidad y tags)
     */
    public function updateDish(Request $request, $restaurantId, $dishId)
    {
        $dish = Dish::where('restaurant_id', $restaurantId)
            ->where('id', $dishId)
            ->first();

        if (!$dish) {
            return response()->json(['error' => 'Dish not found'], 404);
        }

        $validated = $request->validate([
            'category_id'   => 'nullable|integer',
            'category_name' => 'nullable|string|max:100',
            'name'          => 'required|string|max:255',
            'description'   => 'nullable|string',
            'price'         => 'required|numeric|min:0',
            'available'     => 'nullable|boolean',
            'tags'          => 'nullable|array|max:6',
            'tags.*'        => 'string|min:1|max:30',
        ]);

        // Resolver categoría si viene category_id; si no, conservar la actual
        $categoryId = $dish->category_id;
        if (!empty($validated['category_id'])) {
            $category = Category::find($validated['category_id']);
            if ($category) {
                $categoryId = $category->id;
            }
        }

        // Normalizar tags y persistir los nuevos en restaurant_tags (igual que en storeDish)
        $cleanTags = [];
        if (array_key_exists('tags', $validated) && is_array($validated['tags'])) {
            $cleanTags = collect($validated['tags'])
                ->map(function ($tag) {
                    return trim($tag);
                })
                ->filter()
                ->unique()
                ->values()
                ->all();

            foreach ($cleanTags as $tagName) {
                $exists = DB::table('restaurant_tags')
                    ->where('restaurant_id', $restaurantId)
                    ->whereRaw('LOWER(name) = ?', [strtolower($tagName)])
                    ->exists();

                if (!$exists) {
                    DB::table('restaurant_tags')->insert([
                        'restaurant_id' => $restaurantId,
                        'name'          => $tagName,
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ]);
                }
            }
        }

        $dish->update([
            'category_id' => $categoryId,
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price'       => $validated['price'],
            'available'   => array_key_exists('available', $validated)
                ? (bool) $validated['available']
                : (bool) $dish->available,
            'tags'        => $cleanTags,
        ]);

        $dish->load('category');

        return response()->json([
            'success' => true,
            'message' => 'Dish updated successfully',
            'dish'    => [
                'id'            => $dish->id,
                'restaurant_id' => $dish->restaurant_id,
                'category_id'   => $dish->category_id,
                'category_name' => $dish->category ? $dish->category->name : null,
                'category'      => $dish->category
                    ? ($dish->category->slug ?? strtolower($dish->category->name))
                    : 'all',
                'name'          => $dish->name,
                'description'   => $dish->description,
                'price'         => $dish->price,
                'available'     => (bool) $dish->available,
                'video_url'     => $dish->video_url,
                'gallery_urls'  => $dish->gallery_urls ?? [],
                'tags'          => $dish->tags ?? [],
            ],
        ], 200);
    }

    /**
     * Actualizar el estado de disponibilidad (stock) de un platillo en tiempo real
     */
    public function toggleAvailability(Request $request, $restaurantId,$dishId = null)
    {
        $targetDishId = $dishId ?? $restaurantId;
        $dish = Dish::find($targetDishId);

        if (!$dish) {
            return response()->json(['error' => 'Dish not found'], 404);
        }

        if ($request->has('available')) {
            $dish->available = (bool)$request->input('available');
        } else {
            $dish->available = !$dish->available;
        }

        $dish->save();

        return response()->json([
            'success' => true,
            'message' => 'Availability status updated',
            'dish'    => $dish,
        ]);
    }

    /**
     * Eliminar un platillo del menú del restaurante
     */
    public function destroyDish($restaurantId,$dishId)
    {
        $dish = Dish::where('restaurant_id', $restaurantId)->where('id',$dishId)->first();

        if (!$dish) {
            return response()->json(['error' => 'Dish not found'], 404);
        }

        $dish->delete();

        return response()->json([
            'success' => true,
            'message' => 'Dish deleted successfully',
        ]);
    }

    /**
     * Subir y procesar/optimizar video del platillo usando FFmpeg
     */
    public function uploadAndProcessVideo(Request $request,$restaurantId)
    {
        $request->validate([
            'video'   => [
                'required',
                'file',
                'max:102400',
                'mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm,video/3gpp,application/octet-stream',
            ],
            'dish_id' => 'required|exists:dishes,id',
        ]);

        $dish = Dish::findOrFail($request->dish_id);

        $file = $request->file('video');$extension = $file->getClientOriginalExtension() ?: 'mp4';$filename = 'dish_' . $dish->id . '_' . time() . '.' . $extension;
        $originalPath = $file->storeAs('temp',$filename, 'public');

        $fullOriginalPath = storage_path('app/public/' .$originalPath);
        $processedFilename = 'optimized_dish_' .$dish->id . '_' . time() . '.mp4';
        $outputRelativePath = 'videos/' .$processedFilename;
        $fullOutputPath = storage_path('app/public/' .$outputRelativePath);

        if (!file_exists(storage_path('app/public/videos'))) {
            mkdir(storage_path('app/public/videos'), 0755, true);
        }

        $ffmpegCheck = new Process(['which', 'ffmpeg']);
        $ffmpegCheck->run();$hasFfmpeg = $ffmpegCheck->isSuccessful() && trim($ffmpegCheck->getOutput()) !== '';

        if ($hasFfmpeg) {$ffmpegCommand = [
                'ffmpeg',
                '-y',
                '-i', $fullOriginalPath,
                '-vf', 'scale=-2:720',
                '-c:v', 'libx264',
                '-crf', '28',
                '-preset', 'fast',
                '-c:a', 'aac',
                '-b:a', '128k',
                '-movflags', '+faststart',
                $fullOutputPath,
            ];

            $process = new Process($ffmpegCommand);
            $process->setTimeout(300);$process->run();

            if (file_exists($fullOriginalPath)) {
                unlink($fullOriginalPath);
            }

            if (!$process->isSuccessful()) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Error processing video with FFmpeg: ' . $process->getErrorOutput(),
                ], 500);
            }
        } else {
            rename($fullOriginalPath,$fullOutputPath);
        }

        $dish->video_url = asset('storage/' . $outputRelativePath);$dish->save();

        return response()->json([
            'success'   => true,
            'message'   => $hasFfmpeg ? 'Video compressed with FFmpeg' : 'Video saved (no local compression)',
            'video_url' => $dish->video_url,
            'dish'      => $dish,
        ]);
    }

    /**
     * Subir galería de fotos (mínimo 3, máximo 6) para el carrusel del platillo
     */
    public function uploadDishPhotos(Request $request, $restaurantId, $dishId)
    {
        $request->validate([
            'photos'   => 'required|array|min:3|max:6',
            'photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $dish = Dish::where('restaurant_id', $restaurantId)
            ->where('id', $dishId)
            ->firstOrFail();

        $urls = [];
        foreach ($request->file('photos') as $file) {
            $path = $file->store("dishes/{$dish->id}", 'public');
            $urls[] = asset('storage/' . $path);
        }

        $dish->gallery_urls = $urls;
        $dish->save();

        return response()->json([
            'success'      => true,
            'message'      => 'Dish photos uploaded successfully',
            'gallery_urls' => $dish->gallery_urls,
            'dish'         => $dish,
        ]);
    }
}