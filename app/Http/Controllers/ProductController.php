<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Redirect;

class ProductController extends Controller
{
    /**
     * Display a listing of the product.
     */
    public function index(): View
    {
        $products = Product::where('owner_id', Auth::user()->id)->paginate(5);

        return view('profile.products', compact('products'));
    }

    /**
     * Show the form for creating a new product.
     */
    public function create(): View
    {
        return view('profile.addproduct');
    }

    /**
     * Store a newly created product in storage.
     */
    public function store(Request $request): RedirectResponse 
    {
        $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:50'],
            'price' => ['required', 'integer'],
            'amount' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:550'],
            'product_identifier' => ['required', 'string', 'max:100', 'unique:'.Product::class],
            'picture' => ['required', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
        ]);

        $picName = time().Auth::user()->id.'.'.$request->picture->extension();
        $path = $request->picture->move('storage', $picName);

        $product = Product::create([
            'name' => $request->name,
            'category' => $request->category,
            'price' => $request->price,
            'amount' => $request->amount,
            'product_identifier' => $request->product_identifier,
            'description' => $request->description,
            'picture' => $path,
            'owner_id' => Auth::user()->id,
        ]);

        if ($request->exp_date != NULL) {
            $product = Product::where('id', $product->id)->update([
                'expired date' => $request->exp_date,
            ]);
        }

        Auth::user()->increment('unsold', $request->amount);
        Auth::user()->increment('products');

        return Redirect::route('product.index')->with('status', 'Product add successfully! Check it out in list.');
    }

    /**
     * Display the specified product.
     */
    public function show(Product $product): View
    {
        $products = Product::findorfail($product->id);
        return view('profile.productview', compact('products'));
    }

    /**
     * Show the form for editing the specified product.
     */
    public function edit(Product $product): View
    {
        $products = Product::findorfail($product->id);

        return view('profile.updateproduct', compact('products'));
    }

    /**
     * Update the specified product in storage.
     */
    public function update(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'name' => ['string', 'max:200'],
            'category' => ['string', 'max:50'],
            'price' => ['integer'],
            'amount' => ['integer'],
            'description' => ['string', 'max:550'],
            'product_identifier' => ['string', 'max:100'],
        ]);

        if ($request->product_identifier != $product->product_identifier) {
            $request->validate([
                'product_identifier' => ['unique:'.Product::class],
            ]);
        }

        if ($product->amount > $request->amount) {
            Auth::user()->decrement('unsold', ($product->amount - $request->amount));
            Auth::user()->increment('sold', ($product->amount - $request->amount));
        }else{
            Auth::user()->increment('unsold', ($request->amount - $product->amount));
        }

        $products = Product::where('id', $product->id)->update([
            'name' => $request->name,
            'category' => $request->category,
            'price' => $request->price,
            'amount' => $request->amount,
            'product_identifier' => $request->product_identifier,
            'description' => $request->description,
            'owner_id' => Auth::user()->id,
        ]);

        if ($request->exp_date != NULL) {
            $products = Product::where('id', $product->id)->update([
                'exp_date' => $request->exp_date,
            ]);
        }

        return Redirect::route('product.index')->with('status', 'Product updated successfully! Check it out in list.');
    }

    /**
     * Remove the specified product from storage.
     */
    public function destroy(Product $product): RedirectResponse
    {
        Storage::delete($product->picture);

        return Redirect::route('product.index');
    }
}
