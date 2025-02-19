<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;

class ContactController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $contact = Contact::get();
        return view('profile.admin', compact('contact'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('about');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'message' => ['required', 'string'],
            'check' => ['required'],
        ]);

        $contact = Contact::create([
            'name' => $request->first_name." - ".$request->last_name,
            'email' => $request->email,
            'number' => $request->number,
            'message' => $request->message,
        ]);
        
        return Redirect::route('home')->with('status', 'Message sent successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Contact $contact)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Contact $contact)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Contact $contact)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Contact $contact): RedirectResponse
    {
        Contact::destroy($contact);

        return Redirect::route('dashboard')->with('status', 'Message delete successfully');
    }
}
