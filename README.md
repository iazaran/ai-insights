# AI Insights
Using AI LLMs to analyze data and receive insights and charts to improve specific areas of your business. The default LLM is OpenAI, but you can use any other LLMs.

## Requirements
- PHP >=8.1
- Laravel >= 11

## Get Started
Install `iazaran/ai-insights` via the [Composer](https://getcomposer.org/) package manager:

```bash
composer require iazaran/ai-insights
```

Optionally, publish the configuration file

```bash
php artisan vendor:publish --provider="AIInsights\Providers\AIInsightsServiceProvider"
```

Set .env configuration. You can get your OpenAI API key [here](https://platform.openai.com/account/api-keys). Only the key is required. Add the others only when you want to change them, because an empty value replaces the default.

```bash
AI_API_KEY=""

# Optional, with their defaults
AI_BASE_URL="https://api.openai.com/v1"
AI_CHAT_PATH="/chat/completions"
AI_IMAGE_PATH="/images/generations"
AI_CHAT_MODEL="gpt-6-luna"
AI_IMAGE_MODEL="gpt-image-2.6-flare"
AI_MAX_TOKENS=150
AI_REASONING_EFFORT="none"
AI_TEMPERATURE=0.7
AI_IMAGE_SIZE="1024x1024"
AI_INSIGHTS_DEFAULT_GOAL="increase sales"

# Optional, not sent by default
# AI_ORGANIZATION=""
# AI_PROJECT=""
```

### OpenAI models
- OpenAI removed `dall-e-3` on May 12, 2026 and shuts down `gpt-4o-mini` on January 14, 2027. If you published the configuration file or set these models in your .env, change them to the ones above.
- GPT Image models return the image itself instead of a link. It is in the same `url` field as a data URI, so `<img src="...">` keeps working. It can be several megabytes, so save it as a file rather than in a short database column.
- Your OpenAI organization may need to be [verified](https://help.openai.com/en/articles/10910291-api-organization-verification) to use GPT Image models, and an image can take up to two minutes.
- Some models do not support a reasoning effort of `none`. For those, set `AI_REASONING_EFFORT` to a value such as `low`, and `AI_MAX_TOKENS` to a few thousand, because reasoning counts towards it.

Use the `AIInsightsProcessor` class to analyze your data. As default, it will use your last rows in DB

```php
$businessType = 'Retail';
$goal = 'Increase sales';
$tables = ['orders', 'products'];
$limit = 5;
$insights = AIInsightsProcessor::analyze($businessType, $goal, $tables, $limit);
```


And sample response can be like this, if you are using OpenAI:

```php
[
    'insights' => [
        [
            'index' => 0,
            'message' => [
                'role' => 'assistant',
                'content' => "Based on the provided data from the 'orders' and 'products' tables, here are some insights to improve your Retail business and increase sales:\n\n1. Focus on promoting high-margin products: The data shows that Product A has a higher profit margin compared to other products. Consider running targeted marketing campaigns for this item.\n2. Implement a loyalty program: Analyzing customer purchase history reveals repeat buyers. Introduce a loyalty program to incentivize these customers and encourage more frequent purchases.\n3. Optimize inventory management: The product data indicates some items have low stock levels. Ensure popular products are always available to avoid missing sales opportunities.\n4. Personalize marketing efforts: Use customer order history to create personalized product recommendations, potentially increasing cross-selling and upselling."
            ],
            'finish_reason' => 'stop',
        ],
    ],
    'charts' => [
        [
            'url' => 'data:image/png;base64,iVBORw0KGgo...'
        ],
    ]
]
```
