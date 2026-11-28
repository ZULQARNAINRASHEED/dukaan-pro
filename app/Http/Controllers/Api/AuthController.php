<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Shop;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    // =========================
    // REGISTER
    // =========================

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'shop_name' => 'required|string|max:255',
            'shop_type' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $result = DB::transaction(function () use ($validated) {

            // =========================
            // CREATE SHOP
            // =========================

            $shop = Shop::create([
                'name' => $validated['shop_name'],
                'type' => $validated['shop_type'],
            ]);

            // =========================
            // SHOP TYPE CATEGORIES
            // =========================

            $categorySets = [

                'Animal Feed' => [
                    'Animal Feed',
                    'Wheat / Ata',
                    'Corn / Maize',
                    'Khal',
                    'Choker',
                    'Salt',
                    'Seeds',
                    'Fertilizer',
                    'Medicine',
                    'Other',
                ],

                'Sports' => [
                    'Football',
                    'Cricket',
                    'Badminton',
                    'Tennis',
                    'Sports Shoes',
                    'Sports Clothing',
                    'Sports Equipment',
                    'Gym Equipment',
                    'Accessories',
                    'Other',
                ],

                'Commission' => [
                    'Wheat',
                    'Corn / Maize',
                    'Rice',
                    'Cotton',
                    'Sugar Cane',
                    'Fertilizer',
                    'Seeds',
                    'Pesticides',
                    'Other',
                ],

                'General Store' => [
                    'Grocery',
                    'Beverages',
                    'Snacks',
                    'Biscuits',
                    'Household',
                    'Personal Care',
                    'Cleaning',
                    'Dairy',
                    'Other',
                ],

                'Medical' => [
                    'Medicines',
                    'Tablets',
                    'Syrups',
                    'Injections',
                    'Medical Equipment',
                    'First Aid',
                    'Personal Care',
                    'Other',
                ],

                'Other' => [
                    'General',
                    'Accessories',
                    'Equipment',
                    'Supplies',
                    'Other',
                ],
            ];

            // Get categories according to shop type
            $shopType = trim($validated['shop_type']);

            $categories = $categorySets[$shopType]
                ?? $categorySets['Other'];

            // Create categories for this shop only
            foreach ($categories as $categoryName) {

                Category::create([
                    'name' => $categoryName,
                    'description' => null,
                    'shop_id' => $shop->id,
                ]);
            }

            // =========================
            // CREATE USER
            // =========================

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'shop_id' => $shop->id,
            ]);

            return [
                'shop' => $shop,
                'user' => $user,
            ];
        });

        // =========================
        // CREATE TOKEN
        // =========================

        $token = $result['user']
            ->createToken('dukaan-pro-token')
            ->plainTextToken;

        return response()->json([
            'success' => true,

            'message' => 'Registration successful.',

            'data' => [
                'user' => $result['user']->load('shop'),
                'shop' => $result['shop'],
                'token' => $token,
            ],
        ], 201);
    }


    // =========================
    // LOGIN
    // =========================

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::with('shop')
            ->where('email', $validated['email'])
            ->first();

        if (
            !$user ||
            !Hash::check(
                $validated['password'],
                $user->password
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        $token = $user
            ->createToken('dukaan-pro-token')
            ->plainTextToken;

        return response()->json([
            'success' => true,

            'message' => 'Login successful.',

            'data' => [
                'user' => $user,
                'shop' => $user->shop,
                'token' => $token,
            ],
        ]);
    }


    // =========================
    // CURRENT USER
    // =========================

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,

            'data' => [
                'user' => $request->user()->load('shop'),
                'shop' => $request->user()->shop,
            ],
        ]);
    }


    // =========================
    // UPDATE PROFILE
    // =========================

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',

            'email' => [
                'required',
                'email',
                'unique:users,email,' . $user->id,
            ],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        return response()->json([
            'success' => true,

            'message' => 'Profile updated successfully.',

            'data' => [
                'user' => $user->fresh()->load('shop'),
            ],
        ]);
    }


    // =========================
    // CHANGE PASSWORD
    // =========================

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',

            'new_password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        $user = $request->user();

        if (
            !Hash::check(
                $validated['current_password'],
                $user->password
            )
        ) {
            return response()->json([
                'success' => false,

                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make(
                $validated['new_password']
            ),
        ]);

        return response()->json([
            'success' => true,

            'message' => 'Password changed successfully.',
        ]);
    }


    // =========================
    // LOGOUT
    // =========================

    public function logout(Request $request)
    {
        $request
            ->user()
            ->currentAccessToken()
            ->delete();

        return response()->json([
            'success' => true,

            'message' => 'Logout successful.',
        ]);
    }
}