<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Models\UserImage;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $sortBy = $request->query('sort_by', 'images_count');
        $sortDir = $request->query('sort_dir', 'desc');

        $allowedSortBy = ['name', 'city', 'images_count'];
        if (!in_array($sortBy, $allowedSortBy)) {
            $sortBy = 'images_count';
        }

        $users = User::withCount('images')
            ->orderBy($sortBy, $sortDir)
            ->paginate(15);

        return response()->json($users);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request)
    {
        $user = User::create([
            'name' => $request->name,
            'city' => $request->city,
        ]);

        $imagePath = $request->file('image')->store('images', 'public');

        $user->images()->create([
            'image' => $imagePath,
        ]);

        return response()->json($user->load('images'), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        return response()->json($user->load('images'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        $user->update($request->only('name', 'city'));

        if ($request->hasFile('image')) {
            foreach ($user->images as $image) {
                Storage::disk('public')->delete($image->image);
            }
            $user->images()->delete();

            $imagePath = $request->file('image')->store('images', 'public');
            $user->images()->create([
                'image' => $imagePath,
            ]);
        }

        return response()->json($user->load('images'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        foreach ($user->images as $image) {
            Storage::disk('public')->delete($image->image);
        }

        $user->delete();

        return response()->json(null, 204);
    }
}
