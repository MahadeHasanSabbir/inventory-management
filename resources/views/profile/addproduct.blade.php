<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight flex justify-center">
            Add product in inventory
        </h2>
    </x-slot>
    <div class="py-2">
        <div class="max-w-8xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <form method="POST" action="{{ route('product.store') }}" enctype="multipart/form-data">
                        @csrf
                        <!-- Name -->
                        <div>
                            <x-input-label for="name" :value="__('Product name')" />

                            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name"
                                :value="old('name')" required autofocus autocomplete="product name"/>

                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <!-- Category -->
                        <div class="mt-4">
                            <x-input-label for="category" :value="__('Category')" />

                            <x-text-input id="category" class="block mt-1 w-full" type="text" name="category"
                                :value="old('category')" required autocomplete="Category" />

                            <x-input-error :messages="$errors->get('category')" class="mt-2" />
                        </div>

                        <!-- price -->
                        <div class="mt-4">
                            <x-input-label for="price" :value="__('Price')" />

                            <x-text-input id="price" class="block mt-1 w-full" type="number"
                                name="price" :value="old('price')" required autocomplete="Price" />

                            <x-input-error :messages="$errors->get('price')" class="mt-2" />
                        </div>

                        <!-- amount -->
                        <div class="mt-4">
                            <x-input-label for="amount" :value="__('Amount')" />

                            <x-text-input id="amount" class="block mt-1 w-full" type="number"
                                name="amount" :value="old('amount')" required autocomplete="Amount" />

                            <x-input-error :messages="$errors->get('amount')" class="mt-2" />
                        </div>

                        <!-- expire date if has -->
                        <div class="mt-4">
                            <x-input-label for="exp_date" :value="__('Expired date')" />

                            <x-text-input id="exp_date" class="block mt-1 w-full" type="date"
                                name="exp_date" :value="old('exp_date')" autocomplete="exp_date" />

                            <x-input-error :messages="$errors->get('exp_date')" class="mt-2" />
                        </div>

                        <!-- Description -->
                        <div class="mt-4">
                            <x-input-label for="description" :value="__('Product description')" />

                            <textarea name="description" id="description" rows="5"
                                class="block w-full rounded-md border-0 px-3.5 py-2 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:text-sm sm:leading-6"
                                :value="old('description')" required autocomplete="Short description of product"></textarea>

                            <x-input-error :messages="$errors->get('description')" class="mt-2" />
                        </div>

                        <!-- Product identifier -->
                        <div class="mt-4">
                            <x-input-label for="product_identifier" :value="__('Product identifier')" />

                            <x-text-input id="product_identifier" class="block mt-1 w-full" type="text"
                                name="product_identifier" :value="old('product_identifier')" autocomplete="product_identifier" />

                            <x-input-error :messages="$errors->get('product_identifier')" class="mt-2" />
                        </div>

                        <!-- Photo -->
                        <div class="mt-4">
                            <x-input-label for="picture" :value="__('Product photo')"/>
                            <div class="mt-2 flex justify-center rounded-lg border border-dashed border-gray-900/25 px-6 py-6">
                                <div class="text-center">
                                    <svg class="mx-auto h-12 w-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"
                                        aria-hidden="true">
                                        <path fill-rule="evenodd"
                                            d="M1.5 6a2.25 2.25 0 012.25-2.25h16.5A2.25 2.25 0 0122.5 6v12a2.25 2.25 0 01-2.25 2.25H3.75A2.25 2.25 0 011.5 18V6zM3 16.06V18c0 .414.336.75.75.75h16.5A.75.75 0 0021 18v-1.94l-2.69-2.689a1.5 1.5 0 00-2.12 0l-.88.879.97.97a.75.75 0 11-1.06 1.06l-5.16-5.159a1.5 1.5 0 00-2.12 0L3 16.061zm10.125-7.81a1.125 1.125 0 112.25 0 1.125 1.125 0 01-2.25 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                    <div class="mt-4 flex text-sm leading-6 text-gray-600">
                                        <label for="picture"
                                            class="relative cursor-pointer rounded-md bg-white font-semibold text-indigo-600 focus-within:outline-none focus-within:ring-2 focus-within:ring-indigo-600 focus-within:ring-offset-2 hover:text-indigo-500">
                                            <span>Upload a file</span>
                                            <input id="picture" name="picture" type="file" class="sr-only">
                                        </label>
                                        <p class="pl-1">or drag and drop</p>
                                    </div>
                                    <p class="text-xs leading-5 text-gray-600">PNG, JPG, JPEG up to 5 MB</p>
                                </div>
                            </div>
                            <x-input-error :messages="$errors->get('picture')" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-start mt-4">
                            <x-primary-button class="ms-4">
                                {{ __('Save Product') }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>