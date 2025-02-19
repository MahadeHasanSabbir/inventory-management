<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Update product information') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <form method="POST" action="{{ route('product.update', $products->id) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <!-- Name -->
                        <div>
                            <x-input-label for="name" :value="__('Product name')" />

                            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name"
                                :value="$products->name" required autofocus autocomplete="product name"/>

                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <!-- Category -->
                        <div class="mt-4">
                            <x-input-label for="category" :value="__('Category')" />

                            <x-text-input id="category" class="block mt-1 w-full" type="text" name="category"
                                :value="$products->category" required autocomplete="Category" />

                            <x-input-error :messages="$errors->get('category')" class="mt-2" />
                        </div>

                        <!-- price -->
                        <div class="mt-4">
                            <x-input-label for="price" :value="__('Price')" />

                            <x-text-input id="price" class="block mt-1 w-full" type="number"
                                name="price" :value="$products->price" required autocomplete="Price" />

                            <x-input-error :messages="$errors->get('price')" class="mt-2" />
                        </div>

                        <!-- amount -->
                        <div class="mt-4">
                            <x-input-label for="amount" :value="__('Amount')" />

                            <x-text-input id="amount" class="block mt-1 w-full" type="number"
                                name="amount" :value="$products->amount" required autocomplete="Amount" />

                            <x-input-error :messages="$errors->get('amount')" class="mt-2" />
                        </div>

                        <!-- expire date if has -->
                        <div class="mt-4">
                            <x-input-label for="exp_date" :value="__('Expired date')" />

                            <x-text-input id="exp_date" class="block mt-1 w-full" type="date"
                                name="exp_date" :value="$products->exp_date" autocomplete="exp_date" />

                            <x-input-error :messages="$errors->get('exp_date')" class="mt-2" />
                        </div>

                        <!-- Description -->
                        <div class="mt-4">
                            <x-input-label for="description" :value="__('Product description')" />

                            <textarea name="description" id="description" rows="5"
                                class="block w-full rounded-md border-0 px-3.5 py-2 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:text-sm sm:leading-6"
                                required>
                                {{$products->description}}
                            </textarea>

                            <x-input-error :messages="$errors->get('description')" class="mt-2" />
                        </div>

                        <!-- Product identifier -->
                        <div class="mt-4">
                            <x-input-label for="product_identifier" :value="__('Product identifier')" />

                            <x-text-input id="product_identifier" class="block mt-1 w-full" type="text"
                                name="product_identifier" :value="$products->product_identifier" autocomplete="product_identifier" />

                            <x-input-error :messages="$errors->get('product_identifier')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-start mt-4">
                            <x-primary-button class="ms-4">
                                {{ __('Update Product') }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
