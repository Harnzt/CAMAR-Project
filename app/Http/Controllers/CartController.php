<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cart\AddToCartRequest;
use App\Http\Requests\Cart\UpdateCartRequest;
use App\Models\Project;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index()
    {
        $cart = session()->get('cart', []);

        if ($cart !== []) {
            $projects = Project::query()
                ->whereIn('id', array_keys($cart))
                ->get()
                ->keyBy('id');

            foreach ($cart as $id => $item) {
                $project = $projects->get($id);

                if (! $project || $project->verification_status !== 'approved') {
                    unset($cart[$id]);

                    continue;
                }

                $cart[$id]['name'] = $project->name;
                $cart[$id]['image'] = $project->image;
                $cart[$id]['price'] = $project->price_per_ton;
                $cart[$id]['stock'] = $project->stock_available;
            }

            session()->put('cart', $cart);
        }

        $total = collect($cart)->sum(fn ($i) => $i['price'] * $i['quantity']);

        return view('main_page.projects.cart', compact('cart', 'total'));
    }

    public function add(AddToCartRequest $request)
    {
        $project = Project::approved()->findOrFail($request->project_id);
        $cart = session()->get('cart', []);
        $pid = $request->project_id;
        $quantity = (int) $request->quantity;
        $existingQuantity = isset($cart[$pid]) ? (int) $cart[$pid]['quantity'] : 0;
        $stock = (int) $project->stock_available;

        if ($existingQuantity + $quantity > $stock) {
            return response()->json([
                'success' => false,
                'message' => "Stok proyek \"{$project->name}\" hanya tersedia {$stock} ton.",
            ], 422);
        }

        if (isset($cart[$pid])) {
            $cart[$pid]['quantity'] = $existingQuantity + $quantity;
        } else {
            $cart[$pid] = [
                'project_id' => $pid,
                'name' => $project->name,
                'image' => $project->image,
                'price' => $project->price_per_ton,
                'stock' => $stock,
                'quantity' => $quantity,
            ];
        }

        $cart[$pid]['stock'] = $stock;
        $cart[$pid]['price'] = $project->price_per_ton;

        session()->put('cart', $cart);

        return response()->json([
            'success' => true,
            'cart_count' => count($cart),
            'message' => 'Berhasil ditambahkan ke keranjang.',
        ]);
    }

    public function update(UpdateCartRequest $request)
    {
        $cart = session()->get('cart', []);
        $id = $request->id;

        if (isset($cart[$id])) {
            $project = Project::query()->find($cart[$id]['project_id'] ?? $id);

            if (! $project || $project->verification_status !== 'approved') {
                unset($cart[$id]);
                session()->put('cart', $cart);

                return response()->json([
                    'success' => false,
                    'message' => 'Proyek tidak lagi tersedia.',
                ], 422);
            }

            $quantity = (int) $request->quantity;
            $stock = (int) $project->stock_available;

            if ($quantity > $stock) {
                return response()->json([
                    'success' => false,
                    'message' => "Stok proyek hanya tersedia {$stock} ton.",
                ], 422);
            }

            $cart[$id]['quantity'] = $quantity;
            $cart[$id]['stock'] = $stock;
            $cart[$id]['price'] = $project->price_per_ton;
            session()->put('cart', $cart);
        }

        return response()->json(['success' => true]);
    }

    public function remove(Request $request)
    {
        $cart = session()->get('cart', []);
        unset($cart[$request->id]);
        session()->put('cart', $cart);

        return response()->json(['success' => true]);
    }

    public function clear()
    {
        session()->forget('cart');

        return response()->json(['success' => true]);
    }

    public function count()
    {
        return response()->json(['count' => count(session()->get('cart', []))]);
    }
}
