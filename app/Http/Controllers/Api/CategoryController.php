<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * Listado de categorías ordenadas (globales + propias del restaurante si se pasa restaurant_id)
     */
    public function index(Request $request)
    {
        $query = Category::query();

        if ($request->filled('restaurant_id')) {
            $query->where(function ($q) use ($request) {$q->whereNull('restaurant_id')
                  ->orWhere('restaurant_id', $request->restaurant_id);
            });
        } else {
            $query->whereNull('restaurant_id');
        }

        $categories =$query
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'restaurant_id', 'name', 'slug', 'order']);

        return response()->json([
            'status' => 'success',
            'data'   => $categories,
        ]);
    }

    /**
     * Crear nueva categoría global (Solo Superadmin)
     */
    public function store(Request $request)
    {
        $validated =$request->validate([
            'name'  => 'required|string|min:2|max:40|unique:categories,name',
            'order' => 'nullable|integer|min:0',
        ]);

        $slug = Str::slug($validated['name']);
        if (Category::where('slug', $slug)->exists()) {$slug .= '-' . time();
        }

        $nextOrder =$validated['order'] ?? (Category::max('order') + 1);

        $category = Category::create([
            'restaurant_id' => null,
            'name'          => trim($validated['name']),
            'slug'          => $slug,
            'order'         => $nextOrder,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Category created successfully.',
            'data'    => $category,
        ], 201);
    }

    /**
     * Crear categoría propia para un restaurante específico
     */
    public function storeForRestaurant(Request $request,$restaurantId)
    {
        $validated =$request->validate([
            'name'  => 'required|string|min:2|max:40',
            'order' => 'nullable|integer|min:0',
        ]);

        $cleanName = trim($validated['name']);

        // Evitar duplicados en categorías globales o dentro del mismo restaurante
        $exists = Category::where(function ($q) use ($restaurantId) {$q->whereNull('restaurant_id')
                  ->orWhere('restaurant_id', $restaurantId);
            })
            ->whereRaw('LOWER(name) = ?', [strtolower($cleanName)])
            ->first();

        if ($exists) {
            return response()->json([
                'status'  => 'success',
                'message' => 'Category already exists.',
                'data'    => $exists,
            ], 200);
        }

        $slug = Str::slug($cleanName);
        if (Category::where('slug', $slug)->exists()) {
            $slug .= '-' .$restaurantId . '-' . time();
        }

        $nextOrder = $validated['order'] ?? (Category::where('restaurant_id',$restaurantId)->max('order') + 1);

        $category = Category::create([
            'restaurant_id' => $restaurantId,
            'name'          => $cleanName,
            'slug'          => $slug,
            'order'         => $nextOrder,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Restaurant category created successfully.',
            'data'    => $category,
        ], 201);
    }

    /**
     * Eliminar categoría propia de un restaurante (no permite borrar globales)
     */
    public function destroyForRestaurant($restaurantId,$id)
    {
        $category = Category::where('restaurant_id',$restaurantId)
            ->where('id', $id)
            ->firstOrFail();

        if ($category->dishes()->exists()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cannot delete this category because it has active dishes assigned to it.',
            ], 422);
        }

        $category->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Category deleted successfully.',
        ]);
    }

    /**
     * Eliminar categoría global (Solo Superadmin)
     */
    public function destroy($id)
    {
        $category = Category::findOrFail($id);

        if ($category->dishes()->exists()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cannot delete this category because it has active dishes assigned to it.',
            ], 422);
        }

        $category->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Category deleted successfully.',
        ]);
    }
}