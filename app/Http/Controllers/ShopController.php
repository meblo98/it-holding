<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Brand;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductOption;
use App\Models\Quote;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        if ($request->filled('q') && !$request->filled('search')) {
            $request->merge(['search' => $request->input('q')]);
        }

        $request->validate([
            'category_id' => 'nullable|integer|exists:categories,id',
            'brand_id'    => 'nullable|array',
            'brand_id.*'  => 'integer|exists:brands,id',
            'condition'   => 'nullable|string|max:50',
            'blackfriday' => 'nullable|boolean',
            'search'      => 'nullable|string|max:255',
            'q'           => 'nullable|string|max:255',
            'price_min'   => 'nullable|numeric|min:0',
            'price_max'   => 'nullable|numeric|min:0|gte:price_min',
            'sort'        => 'nullable|in:newest,price_asc,price_desc',
        ]);

        $query = Product::where('active', true)->where(function ($q) {
            $q->where('stock', '>', 0)->orWhereNotNull('available_at');
        });

        // Toutes les catégories (à tous les niveaux) : le filtre inclut les sous-catégories et leurs descendantes.
        $allCategories = Category::orderBy('name')->get();

        if ($request->filled('category_id')) {
            $rootId = (int) $request->category_id;
            if ($allCategories->contains('id', $rootId)) {
                $ids = [$rootId];
                $queue = [$rootId];
                while ($queue) {
                    $parent = array_shift($queue);
                    foreach ($allCategories->where('parent_id', $parent) as $child) {
                        if (!in_array($child->id, $ids, true)) {
                            $ids[] = $child->id;
                            $queue[] = $child->id;
                        }
                    }
                }
                $query->whereIn('category_id', $ids);
            }
        }
        if ($request->filled('brand_id')) {
            $query->whereIn('brand_id', (array) $request->input('brand_id'));
        }
        if ($request->filled('condition')) {
            $query->where('condition', $request->condition);
        }
        if ($request->filled('blackfriday')) {
            $query->where('blackfriday', true);
        }
        if ($request->filled('price_min')) {
            $query->where('price', '>=', (float) $request->price_min);
        }
        if ($request->filled('price_max')) {
            $query->where('price', '<=', (float) $request->price_max);
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        switch ($request->input('sort')) {
            case 'price_asc':
                $query->orderBy('price', 'asc');
                break;
            case 'price_desc':
                $query->orderBy('price', 'desc');
                break;
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
        }

        $products = $query->with('images', 'category', 'brand')->paginate(12)->withQueryString();

        // Arbre complet des catégories avec le nombre de produits disponibles (sous-catégories comprises).
        $availableCounts = Product::where('active', true)
            ->where(function ($q) {
                $q->where('stock', '>', 0)->orWhereNotNull('available_at');
            })
            ->selectRaw('category_id, COUNT(*) as n')
            ->groupBy('category_id')
            ->pluck('n', 'category_id');

        $byParent = $allCategories->groupBy(fn ($c) => $c->parent_id ?? 0);
        $build = function ($parentId, $depth = 0) use (&$build, $byParent, $availableCounts) {
            if ($depth > 6) {
                return collect();
            }

            return ($byParent[$parentId] ?? collect())->map(function ($cat) use (&$build, $availableCounts, $depth) {
                $cat->tree = $build($cat->id, $depth + 1);
                $cat->shop_count = (int) ($availableCounts[$cat->id] ?? 0) + (int) $cat->tree->sum('shop_count');

                return $cat;
            })->values();
        };
        $categories = $build(0);

        $brands = Brand::whereHas('products', function ($q) {
            $q->where('active', true)->where(function ($sub) {
                $sub->where('stock', '>', 0)->orWhereNotNull('available_at');
            });
        })->get();
        $conditions = Product::where('active', true)
            ->where(function ($q) {
                $q->where('stock', '>', 0)->orWhereNotNull('available_at');
            })
            ->whereNotNull('condition')
            ->distinct()
            ->pluck('condition');

        $promoProduct = Product::where('active', true)
            ->where(function ($q) {
                $q->where('stock', '>', 0)->orWhereNotNull('available_at');
            })
            ->where(function ($q) {
                $q->where('promo_price', '>', 0)->orWhere('blackfriday', true);
            })
            ->inRandomOrder()
            ->first() 
            ?? Product::where('active', true)
            ->where(function ($q) {
                $q->where('stock', '>', 0)->orWhereNotNull('available_at');
            })
            ->latest()
            ->first();

        return view('pages.shop.index', compact('products', 'categories', 'brands', 'conditions', 'promoProduct'));
    }

    public function show($slug)
    {
        $product = Product::where('slug', $slug)->where('active', true)->with('images', 'category', 'brand')->firstOrFail();
        return view('pages.shop.show', compact('product'));
    }

    public function cart()
    {
        $cart = Session::get('cart', []);
        $total = 0;
        foreach ($cart as $id => $details) {
            $productId = $details['product_id'] ?? $id;
            $product = Product::find($productId);
            if ($product) {
                $optionSum = 0;
                if (!empty($details['options'])) {
                    foreach ($details['options'] as $opt) {
                        $optionSum += $opt['price'];
                    }
                }
                $cart[$id]['price'] = Product::calculateWholesalePrice($product, $details['quantity']) + $optionSum;
            }
            $total += $cart[$id]['price'] * $cart[$id]['quantity'];
        }
        Session::put('cart', $cart);

        // Apply promo code if set
        $discount = 0;
        $promoCode = null;
        if (Session::has('promo_code')) {
            $promoCode = \App\Models\PartnerPromoCode::where('code', Session::get('promo_code'))->where('is_active', true)->first();
            if ($promoCode) {
                $discount = ($total * $promoCode->discount_percent) / 100;
            } else {
                Session::forget('promo_code');
            }
        }
        $discountedTotal = $total - $discount;

        return view('pages.shop.cart', compact('cart', 'total', 'discount', 'discountedTotal', 'promoCode'));
    }

    public function addToCart(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        // Validate quantity
        $quantity = $request->input('quantity', 1);
        if (!$product->isPreorderable() && $quantity > $product->stock) {
            return redirect()->back()->with('error', 'Stock insuffisant. Seulement ' . $product->stock . ' disponible(s).');
        }

        $cart = Session::get('cart', []);

        $selectedOptions = $request->input('options', []);
        $selectedOptions = array_filter($selectedOptions);

        $optionsDetails = [];
        $optionSum = 0;
        $optionIds = [];
        if (!empty($selectedOptions)) {
            foreach ($selectedOptions as $optId) {
                $opt = ProductOption::find($optId);
                if ($opt && $opt->product_id == $product->id) {
                    $optionsDetails[] = [
                        'id' => $opt->id,
                        'name' => $opt->name,
                        'value' => $opt->value,
                        'price' => (float)$opt->price
                    ];
                    $optionSum += (float)$opt->price;
                    $optionIds[] = $opt->id;
                }
            }
        }

        // Handle customization text
        $customization = $request->input('customization');
        // La personnalisation sur mesure n'a pas de sens pour les commandes en volume (5 articles ou plus).
        if ((int) $quantity >= 5) {
            $customization = null;
        }
        if (!empty($customization)) {
            $optionsDetails[] = [
                'id' => null,
                'name' => 'Personnalisation',
                'value' => $customization,
                'price' => 0.00
            ];
        }

        sort($optionIds);
        $cartKey = empty($optionIds) ? (string)$id : $id . '-' . implode('-', $optionIds);
        if (!empty($customization)) {
            $cartKey .= '-' . md5($customization);
        }

        if (isset($cart[$cartKey])) {
            $newQuantity = $cart[$cartKey]['quantity'] + $quantity;
            if (!$product->isPreorderable() && $newQuantity > $product->stock) {
                return redirect()->back()->with('error', 'Stock insuffisant. Seulement ' . $product->stock . ' disponible(s).');
            }
            $cart[$cartKey]['quantity'] = $newQuantity;
            
            // Recalculate price dynamically based on new quantity
            $cart[$cartKey]['price'] = Product::calculateWholesalePrice($product, $newQuantity) + $optionSum;
        } else {
            // determine effective price dynamically based on initial quantity
            $effectivePrice = Product::calculateWholesalePrice($product, $quantity) + $optionSum;

            $cart[$cartKey] = [
                "product_id" => $product->id,
                "name" => $product->name,
                "quantity" => $quantity,
                "price" => $effectivePrice,
                "image" => $product->image ?: ($product->images->first()?->path ?? null),
                "slug" => $product->slug,
                "options" => $optionsDetails
            ];
        }

        Session::put('cart', $cart);
        return redirect()->back()->with('success', 'Produit ajouté au panier !');
    }

    public function updateCart(Request $request)
    {
        $cart = Session::get('cart', []);
        $id = $request->input('id');
        $quantity = $request->input('quantity', 1);

        if (isset($cart[$id])) {
            $productId = $cart[$id]['product_id'] ?? $id;
            $product = Product::findOrFail($productId);

            if (!$product->isPreorderable() && $quantity > $product->stock) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stock insuffisant'
                ], 400);
            }

            if ($quantity <= 0) {
                unset($cart[$id]);
            } else {
                $cart[$id]['quantity'] = $quantity;
                
                $optionSum = 0;
                if (!empty($cart[$id]['options'])) {
                    foreach ($cart[$id]['options'] as $opt) {
                        $optionSum += (float)$opt['price'];
                    }
                }
                $cart[$id]['price'] = Product::calculateWholesalePrice($product, $quantity) + $optionSum;
            }

            Session::put('cart', $cart);

            // Calculate new total
            $total = 0;
            foreach ($cart as $details) {
                $total += $details['price'] * $details['quantity'];
            }

            return response()->json([
                'success' => true,
                'total' => number_format($total, 0, ',', ' ') . ' FCFA',
                'cartCount' => array_sum(array_column($cart, 'quantity'))
            ]);
        }

        return response()->json(['success' => false], 404);
    }

    public function removeFromCart($id)
    {
        $cart = Session::get('cart', []);
        if (isset($cart[$id])) {
            unset($cart[$id]);
            Session::put('cart', $cart);
        }
        return redirect()->back()->with('success', 'Produit retiré du panier.');
    }

    public function applyPromoCode(Request $request)
    {
        $request->validate([
            'code' => 'required|string|max:50',
        ]);

        $promoCode = \App\Models\PartnerPromoCode::where('code', $request->code)
            ->where('is_active', true)
            ->first();

        if (!$promoCode) {
            return redirect()->back()->with('error', 'Code promo invalide ou expiré.');
        }

        Session::put('promo_code', $promoCode->code);

        return redirect()->back()->with('success', 'Code promo appliqué avec succès !');
    }

    public function removePromoCode()
    {
        Session::forget('promo_code');
        return redirect()->back()->with('success', 'Code promo retiré.');
    }

    public function toggleTva(Request $request)
    {
        $apply = (bool) $request->input('apply_tva');
        Session::put('apply_tva', $apply);
        return response()->json(['success' => true]);
    }

    /**
     * Show checkout form
     */
    public function checkout()
    {
        $cart = Session::get('cart', []);
        if (count($cart) === 0) {
            return redirect()->route('shop.index')->with('error', 'Votre panier est vide.');
        }
        $total = 0;
        foreach ($cart as $id => $details) {
            $productId = $details['product_id'] ?? $id;
            $product = Product::find($productId);
            if ($product) {
                $optionSum = 0;
                if (!empty($details['options'])) {
                    foreach ($details['options'] as $opt) {
                        $optionSum += $opt['price'];
                    }
                }
                $cart[$id]['price'] = Product::calculateWholesalePrice($product, $details['quantity']) + $optionSum;
            }
            $total += $cart[$id]['price'] * $cart[$id]['quantity'];
        }

        // Apply promo code if set
        $discount = 0;
        $promoCode = null;
        if (Session::has('promo_code')) {
            $promoCode = \App\Models\PartnerPromoCode::where('code', Session::get('promo_code'))->where('is_active', true)->first();
            if ($promoCode) {
                $discount = ($total * $promoCode->discount_percent) / 100;
            } else {
                Session::forget('promo_code');
            }
        }
        $discountedTotal = $total - $discount;

        $user = Auth::user();
        $client = \App\Models\Client::where('user_id', $user->id)->first();
        if (!$client) {
            $names = explode(' ', $user->name, 2);
            $client = \App\Models\Client::create([
                'user_id'         => $user->id,
                'first_name'      => $names[0] ?? 'Client',
                'last_name'       => $names[1] ?? 'Client',
                'email'           => $user->email,
                'phone'           => $user->phone ?? '770000000',
                'wallet_balance'  => 0,
                'current_balance' => 0,
            ]);
        }
        Session::put('cart', $cart);
        return view('pages.shop.checkout', compact('cart', 'total', 'discount', 'discountedTotal', 'promoCode', 'client'));
    }

    /**
     * Place order (Cash on Delivery)
     */
    public function placeOrder(Request $request)
    {
        $cart = Session::get('cart', []);
        if (count($cart) === 0) {
            return redirect()->route('shop.index')->with('error', 'Votre panier est vide.');
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'required|string|max:1000',
            'city' => 'required|string|max:255',
            'country' => 'required|string|max:255',
            'zip' => 'required|string|max:20',
            'payment_method' => 'required|string|in:bictorys,cod,wallet,credit,wave_manual',
            'delivery_lat' => 'nullable|numeric|between:-90,90',
            'delivery_lng' => 'nullable|numeric|between:-180,180',
        ]);

        // Paiement Wave suspendu (voir config/payments.php) : on bloque avant de créer la commande.
        if ($validated['payment_method'] === 'wave_manual' && !config('payments.wave.enabled')) {
            return back()->withInput()->with('error', config('payments.wave.disabled_message'));
        }

        // calculate total with dynamic wholesale pricing recalculation
        $total = 0;
        foreach ($cart as $id => $details) {
            $productId = $details['product_id'] ?? $id;
            $product = Product::find($productId);
            if ($product) {
                $optionSum = 0;
                if (!empty($details['options'])) {
                    foreach ($details['options'] as $opt) {
                        $optionSum += $opt['price'];
                    }
                }
                $cart[$id]['price'] = Product::calculateWholesalePrice($product, $details['quantity']) + $optionSum;
            }
            $total += $cart[$id]['price'] * $cart[$id]['quantity'];
        }

        // Apply promo code if set
        $discount = 0;
        $promoCode = null;
        if (Session::has('promo_code')) {
            $promoCode = \App\Models\PartnerPromoCode::where('code', Session::get('promo_code'))->where('is_active', true)->first();
            if ($promoCode) {
                $discount = ($total * $promoCode->discount_percent) / 100;
            }
        }

        // Resolve referring partner (promo code has priority over cookie tracking)
        $partnerId = null;
        if ($promoCode) {
            $partnerId = $promoCode->partner_id;
        } else {
            $cookieRef = $request->cookie('partner_ref');
            if ($cookieRef) {
                $cookiePartner = \App\Models\User::where('role', 'partner')
                    ->where('partner_status', 'approved')
                    ->where('partner_code', $cookieRef)
                    ->first();
                if ($cookiePartner) {
                    $partnerId = $cookiePartner->id;
                }
            }
        }
        $subtotalAfterDiscount = $total - $discount;

        // Calculate tax/TVA if requested
        $taxAmount = 0;
        if (Session::get('apply_tva', false)) {
            $taxAmount = $subtotalAfterDiscount * 0.18;
        }
        $grandTotal = $subtotalAfterDiscount + $taxAmount;

        $user = Auth::user();
        $client = \App\Models\Client::where('user_id', $user->id)->first();
        if (!$client) {
            $names = explode(' ', $user->name, 2);
            $client = \App\Models\Client::create([
                'user_id'         => $user->id,
                'first_name'      => $names[0] ?? 'Client',
                'last_name'       => $names[1] ?? 'Client',
                'email'           => $user->email,
                'phone'           => $user->phone ?? '770000000',
                'wallet_balance'  => 0,
                'current_balance' => 0,
            ]);
        }

        // Check wallet balance if wallet payment chosen
        if ($validated['payment_method'] === 'wallet') {
            if (!$client) {
                return redirect()->back()->with('error', 'Vous devez être enregistré comme client pour payer avec le portefeuille.');
            }
            if ($client->wallet_balance < $grandTotal) {
                return redirect()->back()->with('error', 'Solde du portefeuille insuffisant. Solde : ' . number_format($client->wallet_balance, 0) . ' FCFA.');
            }
        }

        // Check credit limit if credit payment chosen
        if ($validated['payment_method'] === 'credit') {
            if (!$client || !$client->is_professional) {
                return redirect()->back()->with('error', 'Seuls les clients professionnels enregistrés peuvent commander à crédit.');
            }
            if (($client->current_balance + $grandTotal) > $client->credit_limit) {
                return redirect()->back()->with('error', 'Plafond de crédit dépassé. Solde dû + Commande : ' . number_format($client->current_balance + $grandTotal, 0) . ' / ' . number_format($client->credit_limit, 0) . ' FCFA.');
            }
        }

        // create order within transaction
        DB::beginTransaction();
        try {
            $fullAddress = $validated['address'] . ', ' . $validated['city'] . ' ' . $validated['zip'] . ', ' . $validated['country'];
            
            $paymentStatus = 'unpaid';
            if ($validated['payment_method'] === 'wallet') {
                $paymentStatus = 'paid';
                $client->decrement('wallet_balance', $grandTotal);
            } elseif ($validated['payment_method'] === 'credit') {
                $client->increment('current_balance', $grandTotal);
            }

            $order = Order::create([
                'user_id' => Auth::id(),
                'client_id' => $client ? $client->id : null,
                'partner_id' => $partnerId,
                'customer_name' => $validated['first_name'] . ' ' . $validated['last_name'],
                'customer_email' => $validated['email'],
                'customer_phone' => $validated['phone'] ?? null,
                'customer_address' => $fullAddress,
                'total_amount' => $grandTotal,
                'status' => 'pending',
                'payment_status' => $paymentStatus,
                'payment_method' => $validated['payment_method'],
                'promo_code_id' => $promoCode ? $promoCode->id : null,
                'discount_amount' => $discount,
                'tax_amount' => $taxAmount,
                'delivery_lat' => $validated['delivery_lat'] ?? null,
                'delivery_lng' => $validated['delivery_lng'] ?? null,
                'delivery_source' => isset($validated['delivery_lat'], $validated['delivery_lng']) ? 'gps' : null,
            ]);

            if ($validated['payment_method'] === 'wallet') {
                \App\Models\WalletTransaction::create([
                    'client_id' => $client->id,
                    'type' => 'payment',
                    'amount' => $grandTotal,
                    'description' => "Paiement de la commande #" . $order->id,
                    'transaction_date' => now(),
                    'order_id' => $order->id,
                ]);
            }

            // Create the Partner Commission record if a partner was resolved
            if ($partnerId) {
                $commissionPercent = $promoCode ? $promoCode->commission_percent : 10.00;
                $commissionAmount = ($total * $commissionPercent) / 100;
                
                \App\Models\PartnerCommission::create([
                    'partner_id' => $partnerId,
                    'order_id' => $order->id,
                    'promo_code_id' => $promoCode ? $promoCode->id : null,
                    'order_amount' => $total,
                    'commission_amount' => $commissionAmount,
                    'status' => 'pending',
                ]);
            }

            foreach ($cart as $id => $details) {
                $productId = $details['product_id'] ?? $id;
                $product = Product::findOrFail($productId);

                // prevent ordering more than stock if not preorderable
                $quantity = $product->isPreorderable() ? $details['quantity'] : min($details['quantity'], $product->stock);

                // Calculate final dynamic unit price to save
                $optionSum = 0;
                if (!empty($details['options'])) {
                    foreach ($details['options'] as $opt) {
                        $optionSum += $opt['price'];
                    }
                }
                $finalItemPrice = Product::calculateWholesalePrice($product, $quantity) + $optionSum;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'price' => $finalItemPrice,
                    'purchase_price' => $product->purchase_price ?? 0.00,
                    'options' => !empty($details['options']) ? $details['options'] : null,
                    'is_preorder' => $product->isPreorderable(),
                ]);

                // reduce stock
                if ($product->is_pack) {
                    // Log stock movement for the pack itself
                    \App\Models\StockMovement::create([
                        'product_id' => $product->id,
                        'quantity'   => -$quantity,
                        'type'       => 'out',
                        'source'     => "Commande #" . $order->id . " (Client: {$order->customer_name})",
                        'notes'      => "Achat du pack {$product->name}",
                    ]);

                    foreach ($product->packItems as $packItem) {
                        if ($packItem->product) {
                            $compQty = $packItem->quantity * $quantity;
                            $packItem->product->decrement('stock', $compQty);

                            \App\Models\StockMovement::create([
                                'product_id' => $packItem->product_id,
                                'quantity'   => -$compQty,
                                'type'       => 'out',
                                'source'     => "Commande #" . $order->id . " (Client: {$order->customer_name})",
                                'notes'      => "Composant de pack: {$product->name}",
                            ]);
                        }
                    }
                } else {
                    $product->decrement('stock', $quantity);

                    // Log stock movement
                    \App\Models\StockMovement::create([
                        'product_id' => $product->id,
                        'quantity'   => -$quantity,
                        'type'       => 'out',
                        'source'     => "Commande #" . $order->id . " (Client: {$order->customer_name})",
                        'notes'      => $product->isPreorderable() ? "Précommande en ligne" : "Achat en ligne",
                    ]);
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur création commande', [
                'message' => $e->getMessage(),
                'user_id' => Auth::id(),
                'cart'    => $cart,
            ]);

            return redirect()->back()->with('error', 'Erreur lors de la création de la commande.');
        }

        // The order (and its stock decrements) is committed at this point. The Bictorys API call is a
        // blocking network request, so it is deliberately made outside the DB transaction to avoid
        // holding the stock row locks for as long as the external call takes. If it fails, the order
        // is compensated (cancelled + stock restored) rather than rolled back.
        $redirectUrl = null;
        if ($validated['payment_method'] === 'bictorys') {
            try {
                $redirectUrl = $this->initiateBictorysPayment($order, $grandTotal);
            } catch (\Exception $e) {
                Log::error('Erreur initiation paiement Bictorys', [
                    'order_id' => $order->id,
                    'message'  => $e->getMessage(),
                ]);
                $this->cancelOrderAndRestoreStock($order, "Échec initiation paiement Bictorys - Commande #" . $order->id);
                return redirect()->back()->with('error', 'Impossible d\'initier le paiement en ligne Bictorys. Veuillez réessayer ou choisir un autre mode de paiement.');
            }
        }

        // Paiement par lien Wave : le paiement est créé ici, la commande reste « en attente » jusqu'à la confirmation.
        $wavePayment = null;
        if ($validated['payment_method'] === 'wave_manual') {
            $wavePayment = \App\Services\ManualPaymentService::start($order, (int) round($grandTotal), Auth::id());
        }

        try {
            \App\Services\WhatsAppService::notifyAdminForOrder($order);
        } catch (\Exception $e) {
            Log::error("Error sending WhatsApp notification: " . $e->getMessage());
        }

        if ($wavePayment) {
            Session::forget('cart');
            Session::forget('promo_code');
            Session::forget('apply_tva');

            return redirect()->route('wave.payment.show', $wavePayment->id);
        }

        if ($redirectUrl) {
            return redirect()->away($redirectUrl);
        }

        // clear cart and promo code for non-bictorys orders
        Session::forget('cart');
        Session::forget('promo_code');
        Session::forget('apply_tva');

        $successMsg = 'Commande passée.';
        if ($validated['payment_method'] === 'wallet') {
            $successMsg .= ' Payée via votre portefeuille.';
        } elseif ($validated['payment_method'] === 'credit') {
            $successMsg .= ' Facturée à terme sur votre crédit professionnel.';
        } else {
            $successMsg .= ' Paiement à la livraison.';
        }

        return redirect()->route('shop.thanks', $order->id)->with('success', $successMsg);
    }

    /**
     * Build the Bictorys "charges" endpoint from the configured base URL, regardless of whether
     * that base URL already ends with a trailing slash and/or already includes "/pay/v1".
     */
    private function bictorysChargesEndpoint(): string
    {
        $baseUrl = rtrim(config('services.bictorys.base_url'), '/');
        if (!str_contains($baseUrl, '/pay/v1')) {
            $baseUrl .= '/pay/v1';
        }

        return $baseUrl . '/charges';
    }

    /**
     * Create a Bictorys payment session for the given order and return the checkout URL to redirect to.
     * The success/error redirect URLs are signed so that only Bictorys' redirect back to this app (and
     * not an arbitrary visitor guessing order ids) can trigger the success/cancellation handling.
     *
     * @throws \Exception if the API call fails or doesn't return a checkout URL.
     */
    private function initiateBictorysPayment(Order $order, float $amount): string
    {
        $response = Http::withHeaders([
            'X-Api-Key' => config('services.bictorys.key'),
            'Content-Type' => 'application/json',
        ])->post($this->bictorysChargesEndpoint(), [
            'amount' => (int) $amount,
            'currency' => 'XOF',
            'paymentReference' => (string) $order->id,
            'merchantReference' => (string) $order->id,
            'successRedirectUrl' => URL::signedRoute('shop.bictorys.success', ['order_id' => $order->id]),
            'errorRedirectUrl' => URL::signedRoute('shop.bictorys.error', ['order_id' => $order->id]),
            'customerObject' => [
                'name' => $order->customer_name,
                'phone' => $order->customer_phone ?? '770000000',
                'email' => $order->customer_email,
            ],
        ]);

        // The Bictorys API returns the checkout URL in the "link" field (older/other integrations may
        // use "redirectUrl"), so support both.
        $redirectUrl = $response->successful()
            ? ($response->json('link') ?? $response->json('redirectUrl'))
            : null;

        if (!$redirectUrl) {
            throw new \Exception('Bictorys payment session creation failed: ' . $response->body());
        }

        return $redirectUrl;
    }

    /**
     * Cancel an order and restore the stock for its items. Shared by the Bictorys error redirect,
     * the failure webhook, and the compensating rollback used when payment initiation itself fails.
     */
    private function cancelOrderAndRestoreStock(Order $order, string $source): void
    {
        if ($order->payment_status === 'failed' || $order->status === 'cancelled') {
            return;
        }

        DB::beginTransaction();
        try {
            $order->update([
                'status' => 'cancelled',
                'payment_status' => 'failed',
            ]);

            foreach ($order->items as $item) {
                $product = $item->product;
                if ($product) {
                    $product->increment('stock', $item->quantity);

                    \App\Models\StockMovement::create([
                        'product_id' => $product->id,
                        'quantity'   => $item->quantity,
                        'type'       => 'in',
                        'source'     => $source,
                        'notes'      => "Retour de stock suite à un échec de paiement Bictorys",
                    ]);
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to cancel order and restore stock #{$order->id}: " . $e->getMessage());
        }
    }

    /**
     * Thank you / order confirmation
     */
    public function thanks(Order $order)
    {
        $user = Auth::user();
        if ($order->user_id !== Auth::id() && !($user && $user->isAdmin())) {
            abort(403);
        }

        $order->load('items.product');
        return view('pages.shop.thanks', compact('order'));
    }

    public function requestQuote(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'options' => 'nullable|array',
            'customization' => 'nullable|string|max:1000',
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $quantity = $validated['quantity'];

        $selectedOptions = $request->input('options', []);
        $selectedOptions = array_filter($selectedOptions);

        $optionSum = 0;
        $optStrings = [];
        $optionsDetails = [];
        if (!empty($selectedOptions)) {
            foreach ($selectedOptions as $optId) {
                $opt = ProductOption::find($optId);
                if ($opt && $opt->product_id == $product->id) {
                    $optionSum += (float)$opt->price;
                    $optStrings[] = $opt->name . ': ' . $opt->value;
                    $optionsDetails[] = [
                        'id' => $opt->id,
                        'name' => $opt->name,
                        'value' => $opt->value,
                        'price' => (float)$opt->price
                    ];
                }
            }
        }

        $customization = $request->input('customization');
        if (!empty($customization)) {
            $optStrings[] = 'Personnalisation: ' . $customization;
        }

        $unitPrice = Product::calculateWholesalePrice($product, $quantity) + $optionSum;
        $totalPrice = $unitPrice * $quantity;

        // Get or create client profile
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login')->with('error', 'Veuillez vous connecter pour demander un devis.');
        }

        $client = \App\Models\Client::where('user_id', $user->id)->first();
        if (!$client) {
            $names = explode(' ', $user->name, 2);
            $client = \App\Models\Client::create([
                'user_id' => $user->id,
                'first_name' => $names[0] ?? 'Client',
                'last_name' => $names[1] ?? 'Client',
                'email' => $user->email,
                'phone' => $user->phone ?? '770000000',
                'wallet_balance' => 0,
                'current_balance' => 0,
            ]);
        }

        // Create Quote
        $nextNumber = 'DEV-' . date('Y') . '-' . str_pad(\App\Models\Quote::count() + 1, 4, '0', STR_PAD_LEFT);
        
        $description = $product->name;
        if (!empty($optStrings)) {
            $description .= ' (' . implode(', ', $optStrings) . ')';
        }

        DB::beginTransaction();
        try {
            $quote = \App\Models\Quote::create([
                'number' => $nextNumber,
                'client_id' => $client->id,
                'client_name' => $client->first_name . ' ' . $client->last_name,
                'client_email' => $client->email,
                'client_phone' => $client->phone,
                'client_address' => $user->address ?? 'Dakar, Sénégal',
                'valid_until' => now()->addDays(30),
                'notes' => "Demande de devis en ligne pour produit sur mesure.",
                'subtotal' => $totalPrice,
                'tax_amount' => 0,
                'total_amount' => $totalPrice,
                'status' => 'draft',
                'share_token' => Str::random(32),
            ]);

            $quote->items()->create([
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
            ]);

            DB::commit();

            return redirect()->route('dashboard.orders')->with('success', 'Votre demande de devis personnalisé (' . $quote->number . ') a été soumise avec succès !');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur demande devis personnalisé', ['message' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Erreur lors de la création de la demande de devis.');
        }
    }

    public function bictorysSuccess(Request $request)
    {
        $orderId = $request->query('order_id');
        $order = Order::findOrFail($orderId);

        // Clear cart
        Session::forget('cart');
        Session::forget('promo_code');
        Session::forget('apply_tva');

        return redirect()->route('shop.thanks', $order->id)->with('success', 'Votre paiement a été initié ou traité avec succès via Bictorys.');
    }

    public function bictorysError(Request $request)
    {
        $orderId = $request->query('order_id');
        $order = Order::find($orderId);

        if ($order) {
            $this->cancelOrderAndRestoreStock($order, "Annulation Commande #" . $order->id);
        }

        return redirect()->route('shop.checkout')->with('error', 'Le paiement en ligne via Bictorys a échoué ou a été annulé.');
    }

    public function bictorysWebhook(Request $request)
    {
        $secret = (string) $request->header('X-Secret-Key', '');
        $expectedSecret = (string) config('services.bictorys.webhook_secret');

        // hash_equals() guards against timing attacks on the shared secret comparison. An empty
        // configured secret must never match an empty header, hence the explicit length check.
        if ($expectedSecret === '' || !hash_equals($expectedSecret, $secret)) {
            Log::warning('Unauthorized Bictorys Webhook attempt', [
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->all();
        Log::info('Bictorys Webhook received', $payload);

        $orderId = $payload['merchantReference'] ?? $payload['paymentReference'] ?? null;
        if (!$orderId) {
            return response()->json(['error' => 'No order reference found'], 400);
        }

        // Souscriptions Garantie & Protection : référence « CARE-{id} ».
        if (str_starts_with((string) $orderId, 'CARE-')) {
            return app(\App\Http\Controllers\CareCheckoutController::class)->webhook($payload);
        }

        $order = Order::find($orderId);
        if (!$order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        $status = $payload['status'] ?? '';
        $event = $payload['event'] ?? '';

        $isSuccessful = ($status === 'succeeded' || $status === 'successful' || $event === 'charge.successful');

        if ($isSuccessful) {
            // Cross-check the amount reported by the webhook against the order's actual total before
            // trusting it, so a mismatched/forged payload can't mark an order paid for the wrong amount.
            $payloadAmount = $payload['amount'] ?? null;
            if ($payloadAmount !== null && (int) $payloadAmount !== (int) round($order->total_amount)) {
                Log::warning("Bictorys webhook amount mismatch for order #{$order->id}", [
                    'expected' => $order->total_amount,
                    'received' => $payloadAmount,
                ]);
                return response()->json(['error' => 'Amount mismatch'], 422);
            }

            if ($order->payment_status !== 'paid') {
                DB::beginTransaction();
                try {
                    $order->update([
                        'payment_status' => 'paid',
                        'status' => 'processing',
                    ]);

                    Log::info("Order #{$order->id} successfully paid via Bictorys webhook.");
                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error("Failed to update order #{$order->id} to paid in webhook: " . $e->getMessage());
                    return response()->json(['error' => 'Internal server error'], 500);
                }
            }
        } elseif ($status === 'failed' || $event === 'charge.failed') {
            $this->cancelOrderAndRestoreStock($order, "Annulation Commande #" . $order->id . " (Webhook Bictorys)");
        }

        return response()->json(['status' => 'ok']);
    }
}
