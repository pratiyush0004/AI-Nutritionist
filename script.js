// Chat Elements
const chatContainer = document.getElementById('chat-container');
const userInput = document.getElementById('user-input');
const sendButton = document.querySelector('button[onclick="sendMessage()"]');
const chatButton = document.getElementById('chatButton');
const chatModal = document.getElementById('chatModal');
const closeChatButton = document.getElementById('closeChatButton');

// Form Elements
const nutritionForm = document.getElementById('nutritionForm');
const nutritionPlan = document.getElementById('nutritionPlan');
const goalSelect = document.getElementById('goalSelect');
const goalWeightContainer = document.getElementById('goalWeightContainer');
const goalWeightInput = document.getElementById('goalWeight');
const weightDifference = document.getElementById('weightDifference');
const currentWeightInput = document.querySelector('input[name="weight"]');

// Chat Modal Controls
chatButton.addEventListener('click', () => {
    chatModal.classList.add('active');
    if (!chatContainer.querySelector('.chat-message')) {
        addMessage("Hello! I'm your AI Nutritionist. How can I help you today?", 'bot');
    }
});

closeChatButton.addEventListener('click', () => {
    chatModal.classList.remove('active');
});

// Close modal when clicking outside
chatModal.addEventListener('click', (e) => {
    if (e.target === chatModal) {
        chatModal.classList.remove('active');
    }
});

// Handle goal selection
goalSelect.addEventListener('change', function() {
    const selectedGoal = this.value;
    const weightRelatedGoals = ['weight_loss', 'weight_gain'];
    
    if (weightRelatedGoals.includes(selectedGoal)) {
        goalWeightContainer.classList.remove('hidden');
        goalWeightInput.required = true;
        
        // Set min and max values based on current weight if available
        if (currentWeightInput.value) {
            const currentWeight = parseFloat(currentWeightInput.value);
            if (selectedGoal === 'weight_loss') {
                goalWeightInput.max = currentWeight - 0.1;
                goalWeightInput.min = Math.max(currentWeight * 0.5, 40); // Minimum healthy weight
            } else {
                goalWeightInput.min = currentWeight + 0.1;
                goalWeightInput.max = currentWeight * 1.5; // Reasonable maximum weight gain
            }
        }
    } else {
        goalWeightContainer.classList.add('hidden');
        goalWeightInput.required = false;
        goalWeightInput.value = '';
        weightDifference.textContent = '';
    }
});

// Calculate weight difference
function updateWeightDifference() {
    if (currentWeightInput.value && goalWeightInput.value) {
        const currentWeight = parseFloat(currentWeightInput.value);
        const goalWeight = parseFloat(goalWeightInput.value);
        const difference = goalWeight - currentWeight;
        
        if (!isNaN(difference)) {
            const absValue = Math.abs(difference).toFixed(1);
            if (difference < 0) {
                weightDifference.textContent = `${absValue}kg to lose`;
                weightDifference.className = 'text-sm text-orange-600';
            } else if (difference > 0) {
                weightDifference.textContent = `${absValue}kg to gain`;
                weightDifference.className = 'text-sm text-green-600';
            } else {
                weightDifference.textContent = 'No change needed';
                weightDifference.className = 'text-sm text-gray-600';
            }
        }
    }
}

currentWeightInput.addEventListener('input', updateWeightDifference);
goalWeightInput.addEventListener('input', updateWeightDifference);

// Update goal weight constraints when current weight changes
currentWeightInput.addEventListener('change', function() {
    if (goalSelect.value === 'weight_loss' || goalSelect.value === 'weight_gain') {
        const currentWeight = parseFloat(this.value);
        if (!isNaN(currentWeight)) {
            if (goalSelect.value === 'weight_loss') {
                goalWeightInput.max = currentWeight - 0.1;
                goalWeightInput.min = Math.max(currentWeight * 0.5, 40);
            } else {
                goalWeightInput.min = currentWeight + 0.1;
                goalWeightInput.max = currentWeight * 1.5;
            }
            // Reset goal weight if it's outside new bounds
            if (goalWeightInput.value) {
                const goalWeight = parseFloat(goalWeightInput.value);
                if (goalWeight > goalWeightInput.max || goalWeight < goalWeightInput.min) {
                    goalWeightInput.value = '';
                    weightDifference.textContent = '';
                }
            }
        }
    }
});

// Handle form submission
nutritionForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    
    const formData = new FormData(nutritionForm);
    const data = Object.fromEntries(formData.entries());
    
    // Show loading state
    nutritionPlan.innerHTML = '<p class="text-gray-600">Generating your personalized nutrition plan...</p>';
    
    try {
        const response = await fetch('index.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                ...data,
                type: 'nutrition_plan'
            })
        });
        
        const result = await response.json();
        
        if (!response.ok) {
            throw new Error(result.message || 'Failed to generate nutrition plan');
        }
        
        if (result.success) {
            nutritionPlan.innerHTML = `<div class="prose">${formatMessage(result.message)}</div>`;
        } else {
            throw new Error(result.message || 'Failed to generate nutrition plan');
        }
    } catch (error) {
        nutritionPlan.innerHTML = `
            <div class="bg-red-50 border-l-4 border-red-500 p-4">
                <p class="text-red-700">Error: ${error.message}</p>
            </div>
        `;
    }
});

// Chat functionality
function addMessage(message, sender, isError = false) {
    const messageDiv = document.createElement('div');
    messageDiv.className = `chat-message ${sender}${isError ? ' error' : ''}`;
    
    // Convert line breaks to paragraphs
    const paragraphs = message.split('\n').filter(line => line.trim() !== '');
    const messageHTML = paragraphs.map(p => `<p>${p}</p>`).join('');
    
    messageDiv.innerHTML = messageHTML;
    chatContainer.appendChild(messageDiv);
    chatContainer.scrollTop = chatContainer.scrollHeight;
}

async function sendMessage() {
    const message = userInput.value.trim();
    
    if (!message) {
        alert('Please enter your question');
        return;
    }
    
    // Disable input while processing
    userInput.disabled = true;
    sendButton.disabled = true;
    
    try {
        // Add user message to chat
        addMessage(message, 'user');
        userInput.value = '';
        
        // Show loading message
        addMessage('Thinking...', 'bot');
        
        // Send message to server
        const response = await fetch('index.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ 
                message: message,
                type: 'chat'
            })
        });
        
        // Remove loading message
        chatContainer.removeChild(chatContainer.lastChild);
        
        const data = await response.json();
        
        if (!response.ok) {
            throw new Error(data.message || 'An error occurred while processing your request');
        }
        
        if (data.success) {
            addMessage(data.message, 'bot');
        } else {
            throw new Error(data.message || 'Unknown error occurred');
        }
    } catch (error) {
        console.error('Error:', error);
        addMessage(error.message || 'Sorry, there was an error processing your request. Please try again.', 'bot', true);
    } finally {
        // Re-enable input
        userInput.disabled = false;
        sendButton.disabled = false;
        userInput.focus();
    }
}

// Add event listener for Enter key (Shift + Enter for new line)
userInput.addEventListener('keydown', function(e) {
    if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        sendMessage();
    }
});

// Format message with markdown-like syntax and HTML
function formatMessage(message) {
    if (!message) return '';

    // Split into lines and filter out empty ones
    let lines = message.split('\n').map(line => line.trim());
    let formattedLines = [];
    let inList = false;
    let listItems = [];

    lines.forEach(line => {
        if (!line) {
            // Handle empty lines
            if (inList) {
                // Close the list if we were in one
                formattedLines.push(`<ul class="list-disc ml-6 mb-4">${listItems.join('')}</ul>`);
                listItems = [];
                inList = false;
            }
            return;
        }

        // Handle numbered headers (e.g., "1. Title")
        if (line.match(/^\d+\./)) {
            if (inList) {
                formattedLines.push(`<ul class="list-disc ml-6 mb-4">${listItems.join('')}</ul>`);
                listItems = [];
                inList = false;
            }
            formattedLines.push(`<h3 class="font-bold text-lg mt-6 mb-3">${line}</h3>`);
            return;
        }

        // Handle bullet points
        if (line.startsWith('-') || line.startsWith('•')) {
            inList = true;
            listItems.push(`<li class="mb-1">${line.substring(1).trim()}</li>`);
            return;
        }

        // Handle regular text
        if (inList) {
            formattedLines.push(`<ul class="list-disc ml-6 mb-4">${listItems.join('')}</ul>`);
            listItems = [];
            inList = false;
        }

        // Bold text between asterisks
        line = line.replace(/\*([^\*]+)\*/g, '<strong>$1</strong>');
        
        // Handle headers (all caps lines as subheaders)
        if (line === line.toUpperCase() && line.length > 3) {
            formattedLines.push(`<h4 class="font-semibold text-md mt-4 mb-2">${line}</h4>`);
        } else {
            formattedLines.push(`<p class="mb-3">${line}</p>`);
        }
    });

    // Close any remaining list
    if (inList) {
        formattedLines.push(`<ul class="list-disc ml-6 mb-4">${listItems.join('')}</ul>`);
    }

    return formattedLines.join('');
} 