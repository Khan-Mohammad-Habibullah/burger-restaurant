<?php
/**
 * Sample menu, added by the installer if you tick "Add a sample menu".
 * Edit or delete every item from the admin panel. Calories and CO2e values are examples only.
 */
declare(strict_types=1);
defined('APP') || exit;

function seed_menu(): void
{
    $now = time();
    $burgers = [
        ['Gnista Classic', 'Smashed Swedish beef, melted cheddar, pickles, onion and our house sauce on a toasted potato bun.',
            10900, "House sauce\nPickles\nDiced onion\nCheddar\nBeef patty", 'gluten,milk,egg,mustard', '', 640, 2100, 0, 0],
        ['Double Spark', 'Two smashed patties, double cheddar, crispy bacon, fried onions and smoky chipotle mayo.',
            14900, "Chipotle mayo\nCrispy onions\nBacon\nCheddar\nBeef patty\nCheddar\nBeef patty", 'gluten,milk,egg,mustard', '', 980, 3900, 0, 1],
        ['Hot Pickle', 'Beef, pepper jack, jalapeños, spicy pickles, lettuce and sriracha mayo. Brings the heat.',
            12500, "Sriracha mayo\nJalapeños\nPickles\nLettuce\nPepper jack\nBeef patty", 'gluten,milk,egg', '', 710, 2200, 2, 0],
        ['Halloumi Garden', 'Grilled halloumi, tomato, crisp lettuce, red onion and garlic aioli.',
            11900, "Garlic aioli\nLettuce\nTomato\nRed onion\nGrilled halloumi", 'gluten,milk,egg', 'vegetarian', 690, 1400, 0, 0],
        ['Green Smash', 'A plant-based patty with vegan cheese, tomato, lettuce, pickles and vegan house sauce.',
            11900, "Vegan house sauce\nPickles\nLettuce\nTomato\nVegan cheese\nPlant patty", 'gluten,soy,mustard', 'vegetarian,vegan', 600, 500, 0, 0],
        ['Crispy Chicken', 'Buttermilk-fried chicken thigh, lettuce, pickles and mayo.',
            11900, "Mayo\nPickles\nLettuce\nCrispy chicken", 'gluten,egg,milk,mustard', 'halal', 720, 900, 0, 0],
    ];
    $ids = [];
    foreach ($burgers as $i => [$name, $desc, $price, $ing, $all, $diet, $kcal, $co2, $spicy, $featured]) {
        $ids[$name] = insert_row('burgers', [
            'name' => $name, 'description' => $desc, 'price' => $price, 'ingredients' => $ing,
            'allergens' => $all, 'diet' => $diet, 'kcal' => $kcal, 'co2e' => $co2, 'spicy' => $spicy,
            'image' => null, 'featured' => $featured, 'available' => 1, 'sort' => $i * 10,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }
    $meals = [
        ['Classic Meal', 'Gnista Classic with a side and a drink.', 'Gnista Classic', 14900],
        ['Double Spark Meal', 'Double Spark with a side and a drink.', 'Double Spark', 18900],
        ['Green Smash Meal', 'Green Smash with a side and a drink.', 'Green Smash', 15900],
        ['Crispy Chicken Meal', 'Crispy Chicken with a side and a drink.', 'Crispy Chicken', 15900],
    ];
    foreach ($meals as $i => [$name, $desc, $burger, $price]) {
        insert_row('meals', [
            'name' => $name, 'description' => $desc, 'burger_id' => $ids[$burger], 'price' => $price,
            'image' => null, 'available' => 1, 'sort' => $i * 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
    // name, kind, description, price, meal upcharge, allergens, diet, kcal, co2e, sold alone
    $addons = [
        ['Extra cheddar', 'topping', '', 1000, 0, 'milk', 'vegetarian', 80, 250, 0],
        ['Bacon', 'topping', '', 1500, 0, '', '', 110, 400, 0],
        ['Extra beef patty', 'topping', '', 3000, 0, '', '', 250, 1800, 0],
        ['Jalapeños', 'topping', '', 800, 0, '', 'vegetarian,vegan', 5, 20, 0],
        ['Fried egg', 'topping', '', 1200, 0, 'egg', 'vegetarian', 90, 200, 0],
        ['Crispy onions', 'topping', '', 800, 0, 'gluten', 'vegetarian,vegan', 60, 50, 0],
        ['Chipotle mayo dip', 'sauce', '', 1000, 0, 'egg', 'vegetarian', 100, 80, 1],
        ['Truffle mayo dip', 'sauce', '', 1200, 0, 'egg', 'vegetarian', 110, 90, 1],
        ['Ketchup', 'sauce', '', 500, 0, '', 'vegetarian,vegan', 20, 20, 0],
        ['Fries', 'side', 'Skin-on fries with sea salt.', 3900, 0, '', 'vegetarian,vegan', 380, 200, 1],
        ['Sweet potato fries', 'side', 'With smoked paprika salt.', 4900, 1500, '', 'vegetarian,vegan', 410, 250, 1],
        ['Onion rings', 'side', 'Beer-battered, six pieces.', 4500, 1000, 'gluten,milk', 'vegetarian', 420, 300, 1],
        ['Side salad', 'side', 'Leaves, cucumber and lemon dressing.', 3900, 0, '', 'vegetarian,vegan', 120, 150, 1],
        ['Soft drink 33 cl', 'drink', 'Cola, sugar-free cola or orange.', 2900, 0, '', 'vegetarian,vegan', 140, 150, 1],
        ['Sparkling water', 'drink', '', 2500, 0, '', 'vegetarian,vegan', 0, 100, 1],
        ['Lingonberry lemonade', 'drink', 'Made in-house.', 3500, 500, '', 'vegetarian,vegan', 160, 180, 1],
        ['Vanilla milkshake', 'drink', 'Thick, made with real ice cream.', 5500, 2500, 'milk', 'vegetarian', 520, 900, 1],
        ['Soft serve with caramel', 'dessert', 'Vanilla soft serve with salted caramel.', 3500, 0, 'milk', 'vegetarian', 260, 500, 1],
    ];
    foreach ($addons as $i => [$name, $kind, $desc, $price, $up, $all, $diet, $kcal, $co2, $alone]) {
        insert_row('addons', [
            'name' => $name, 'kind' => $kind, 'description' => $desc, 'price' => $price, 'meal_upcharge' => $up,
            'allergens' => $all, 'diet' => $diet, 'kcal' => $kcal, 'co2e' => $co2, 'image' => null,
            'sold_alone' => $alone, 'available' => 1, 'sort' => $i * 10, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
