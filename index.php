<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Load environment variables with debug info
$env_file_path = __DIR__ . '/.env';
if (!file_exists($env_file_path)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: .env file not found at: ' . $env_file_path
    ]);
    exit;
}

$env = parse_ini_file($env_file_path);
if ($env === false) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: Failed to parse .env file'
    ]);
    exit;
}

if (!isset($env['GOOGLE_API_KEY'])) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: GOOGLE_API_KEY not found in .env file'
    ]);
    exit;
}

$GOOGLE_API_KEY = $env['GOOGLE_API_KEY'];

// Handle POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        $input = file_get_contents('php://input');
        if (!$input) {
            throw new Exception('No input data received');
        }

        $data = json_decode($input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON: ' . json_last_error_msg());
        }
        
        // Check request type
        if (!isset($data['type'])) {
            throw new Exception('Request type not specified');
        }

        // Prepare query based on request type
        if ($data['type'] === 'chat') {
            if (!isset($data['message']) || empty($data['message'])) {
                throw new Exception('Please provide a message');
            }
            $query = "You are a friendly and knowledgeable AI assistant with expertise in nutrition and general wellness. 
            You can engage in casual conversation while providing accurate information. When discussing nutrition, 
            provide scientific, evidence-based advice. For other topics, be helpful and engaging while maintaining a professional tone.

            Previous context: You are having a friendly conversation with a user who might ask about nutrition, health, 
            or any other topic.

            User's message: " . $data['message'] . "

            Please provide a natural, conversational response. If the question is about nutrition or health, 
            include relevant scientific information. For other topics, be friendly and helpful while staying professional.";
        } else if ($data['type'] === 'nutrition_plan') {
            // Validate required fields for nutrition plan
            $required_fields = ['age', 'weight', 'height', 'gender', 'activity_level', 'goal', 'health_conditions', 'dietary_restrictions'];
            $missing_fields = array_filter($required_fields, function($field) use ($data) {
                return !isset($data[$field]) || $data[$field] === '';
            });
            
            if (!empty($missing_fields)) {
                throw new Exception('Missing required fields: ' . implode(', ', $missing_fields));
            }

            $query = "As a nutrition expert, create a detailed and personalized nutrition plan for someone with the following characteristics:
Age: {$data['age']} years
Weight: {$data['weight']} kg
Height: {$data['height']} cm
Gender: {$data['gender']}
Activity Level: {$data['activity_level']}
Goal: {$data['goal']}" . 
(isset($data['goal_weight']) && $data['goal_weight'] !== '' ? "
Goal Weight: {$data['goal_weight']} kg
Weight Change Needed: " . (floatval($data['goal_weight']) - floatval($data['weight'])) . " kg" : "") . "
Health Conditions: {$data['health_conditions']}
Dietary Restrictions: {$data['dietary_restrictions']}

Please provide a comprehensive plan including:
1. Daily caloric needs (with specific adjustments for weight goals)
2. Recommended rate of weight change (if applicable)
3. Macronutrient distribution
4. Meal timing and frequency
5. Specific food recommendations
6. Foods to avoid
7. Sample meal plan
8. Hydration guidelines
9. Exercise recommendations
10. Supplements (if necessary)
11. Timeline and milestones
12. Additional lifestyle recommendations

Format the response in clear sections with headers and include specific, actionable advice for achieving the stated goals.";
        } else {
            throw new Exception('Invalid request type');
        }
        
        // Call Gemini API
        $url = "https://generativelanguage.googleapis.com/v1/models/gemini-1.5-flash:generateContent?key=" . $GOOGLE_API_KEY;
        
        $payload = [
            "contents" => [
                [
                    "parts" => [
                        [
                            "text" => $query
                        ]
                    ]
                ]
            ],
            "generationConfig" => [
                "temperature" => 0.7,
                "maxOutputTokens" => 2048,
                "topP" => 0.8,
                "topK" => 40
            ]
        ];
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json'
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);
        
        $response = curl_exec($ch);
        
        if ($response === false) {
            throw new Exception('CURL Error: ' . curl_error($ch));
        }
        
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            $error_data = json_decode($response, true);
            $error_message = isset($error_data['error']['message']) 
                ? $error_data['error']['message'] 
                : 'Unknown API error';
            throw new Exception($error_message);
        }
        
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Failed to parse API response: ' . json_last_error_msg());
        }
        
        if (!isset($result['candidates'][0]['content']['parts'][0]['text'])) {
            throw new Exception('Unexpected API response format');
        }
        
        echo json_encode([
            'success' => true,
            'message' => $result['candidates'][0]['content']['parts'][0]['text']
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Nutritionist & Diet Planner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
</head>
<body class="bg-gradient-to-r from-green-100 to-blue-100 min-h-screen">
    <nav class="bg-white shadow-lg">
        <div class="max-w-6xl mx-auto px-4">
            <div class="flex justify-between items-center h-16">
                <div class="flex items-center">
                    <span class="text-2xl font-bold text-green-600">AI Nutritionist</span>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-6xl mx-auto px-4 py-8">
        <div class="text-center mb-12">
            <h1 class="text-4xl font-bold text-gray-800 mb-4">Your Personal AI Nutritionist & Diet Planner</h1>
            <p class="text-xl text-gray-600 mb-4">Get personalized nutrition advice and detailed meal plans</p>
        </div>

        <div class="grid md:grid-cols-2 gap-8">
            <!-- User Information Form -->
            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-semibold text-gray-800 mb-4">Personal Information</h2>
                <form id="nutritionForm" class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 mb-2">Age</label>
                            <input type="number" name="age" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Gender</label>
                            <select name="gender" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                                <option value="">Select Gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 mb-2">Height (cm)</label>
                            <input type="number" name="height" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                        </div>
                        <div>
                            <label class="block text-gray-700 mb-2">Weight (kg)</label>
                            <input type="number" name="weight" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                        </div>
                    </div>

                    <div>
                        <label class="block text-gray-700 mb-2">Activity Level</label>
                        <select name="activity_level" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                            <option value="">Select Activity Level</option>
                            <option value="sedentary">Sedentary (little or no exercise)</option>
                            <option value="light">Light (exercise 1-3 times/week)</option>
                            <option value="moderate">Moderate (exercise 3-5 times/week)</option>
                            <option value="active">Active (exercise 6-7 times/week)</option>
                            <option value="very_active">Very Active (intense exercise daily)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-gray-700 mb-2">Goal</label>
                        <select name="goal" id="goalSelect" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" required>
                            <option value="">Select Your Goal</option>
                            <option value="weight_loss">Weight Loss</option>
                            <option value="weight_gain">Weight Gain</option>
                            <option value="maintenance">Maintain Weight</option>
                            <option value="muscle_gain">Build Muscle</option>
                            <option value="general_health">Improve General Health</option>
                        </select>
                    </div>

                    <div id="goalWeightContainer" class="hidden">
                        <label class="block text-gray-700 mb-2">Goal Weight (kg)</label>
                        <div class="flex items-center gap-2">
                            <input type="number" name="goal_weight" id="goalWeight" 
                                   class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" 
                                   step="0.1" min="0">
                            <div class="text-sm text-gray-500" id="weightDifference"></div>
                        </div>
                        <p class="text-sm text-gray-500 mt-1">Enter your target weight in kilograms</p>
                    </div>

                    <div>
                        <label class="block text-gray-700 mb-2">Health Conditions</label>
                        <textarea name="health_conditions" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" 
                                placeholder="List any health conditions (e.g., diabetes, hypertension) or write 'none'"></textarea>
                    </div>

                    <div>
                        <label class="block text-gray-700 mb-2">Dietary Restrictions</label>
                        <textarea name="dietary_restrictions" class="w-full p-2 border rounded focus:ring-2 focus:ring-green-500" 
                                placeholder="List any dietary restrictions (e.g., vegetarian, gluten-free) or write 'none'"></textarea>
                    </div>

                    <button type="submit" class="w-full bg-green-600 text-white px-6 py-3 rounded-lg hover:bg-green-700 transition-colors">
                        Get Nutrition Plan
                    </button>
                </form>
            </div>

            <!-- Results Section -->
            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-semibold text-gray-800 mb-4">Your Nutrition Plan</h2>
                <div id="nutritionPlan" class="prose max-w-none">
                    <p class="text-gray-600">Fill out the form to get your personalized nutrition plan.</p>
                </div>
            </div>
        </div>
    </main>

    <!-- Floating Chat Button -->
    <button id="chatButton" class="fixed bottom-6 right-6 bg-green-600 text-white p-4 rounded-full shadow-lg hover:bg-green-700 transition-colors">
        <i class="fas fa-comments text-2xl"></i>
    </button>

    <!-- Chat Modal -->
    <div id="chatModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl m-4 h-[80vh] flex flex-col">
            <div class="p-4 border-b flex justify-between items-center">
                <h3 class="text-xl font-semibold text-gray-800">Chat with AI Nutritionist</h3>
                <button id="closeChatButton" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div id="chat-container" class="flex-1 overflow-y-auto p-4 bg-gray-50"></div>
            <div class="p-4 border-t">
                <div class="flex gap-2">
                    <textarea id="user-input" class="flex-1 p-2 border rounded-lg resize-none focus:ring-2 focus:ring-green-500" 
                            rows="3" placeholder="Ask me anything about nutrition..."></textarea>
                    <button onclick="sendMessage()" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <footer class="bg-white shadow-lg mt-12">
        <div class="max-w-6xl mx-auto px-4 py-6">
            <p class="text-center text-gray-600">© 2024 AI Nutritionist. All rights reserved.</p>
        </div>
    </footer>

    <script src="script.js"></script>
</body>
</html> 