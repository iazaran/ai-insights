<?php

namespace AIInsights;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class AIInsights
{
    /**
     * The HTTP client instance.
     *
     * @var Client
     */
    protected static Client $client;

    /**
     * The base URL for the AI API.
     *
     * @var string
     */
    protected static string $baseUrl;

    /**
     * The path for chat completions.
     *
     * @var string
     */
    protected static string $chatPath;

    /**
     * The path for image generations.
     *
     * @var string
     */
    protected static string $imagePath;

    /**
     * The AI API key.
     *
     * @var string
     */
    protected static mixed $apiKey;

    /**
     * The AI organization ID.
     *
     * @var string|null
     */
    protected static mixed $organization;

    /**
     * The AI project ID.
     *
     * @var string|null
     */
    protected static mixed $project;

    /**
     * The AI model to use.
     *
     * @var string
     */
    protected static mixed $chatModel;

    /**
     * The AI model to use for image creation.
     *
     * @var string
     */
    protected static mixed $imageModel;

    /**
     * The maximum number of tokens for the AI response.
     *
     * @var int
     */
    protected static mixed $maxTokens;

    /**
     * The temperature setting for the AI API.
     *
     * @var float
     */
    protected static mixed $temperature;

    /**
     * The image size for the AI API.
     *
     * @var string
     */
    protected static mixed $imageSize;

    /**
     * The reasoning effort for OpenAI models that support it.
     *
     * @var string|null
     */
    protected static mixed $reasoningEffort;

    /**
     * AIInsights constructor.
     *
     * Initializes the HTTP client and sets the API key from the configuration.
     */
    public function __construct()
    {
        // Initialize the HTTP client
        self::$client = new Client();

        // Set the API key, model and max tokens from the configuration
        self::$baseUrl = config('ai-insights.ai_base_url');
        self::$chatPath = config('ai-insights.ai_chat_path');
        self::$imagePath = config('ai-insights.ai_image_path');
        self::$apiKey = config('ai-insights.ai_api_key');
        self::$organization = config('ai-insights.ai_organization');
        self::$project = config('ai-insights.ai_project');
        self::$chatModel = config('ai-insights.ai_chat_model');
        self::$imageModel = config('ai-insights.ai_image_model');
        self::$maxTokens = config('ai-insights.ai_max_tokens');
        self::$temperature = config('ai-insights.ai_temperature');
        self::$imageSize = config('ai-insights.ai_image_size');
        self::$reasoningEffort = config('ai-insights.ai_reasoning_effort');
    }

    /**
     * Send a request to the AI API.
     *
     * @param array $prompts The input prompts for the AI model.
     * @return array The decoded JSON response from the API.
     * @throws GuzzleException
     */
    public static function sendRequest(array $prompts): array
    {
        // Initialize headers array with required authentication and content type
        $headers = [
            'Authorization' => 'Bearer ' . self::$apiKey,
            'Content-Type'  => 'application/json',
        ];

        // Add organization ID to headers if it's set
        if (self::$organization) {
            $headers['OpenAI-Organization'] = self::$organization;
        }

        // Add project ID to headers if it's set
        if (self::$project) {
            $headers['OpenAI-Project'] = self::$project;
        }

        // Send a POST request to the AI API
        $chatResponse = self::$client->post(self::$baseUrl . self::$chatPath, [
            'headers' => $headers,
            'json' => array_merge([
                'model' => self::$chatModel,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'User has some data and wants to know how to improve their business. Provide insights on how to improve the business, but based on the data provided.'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompts['chat_prompt']
                    ]
                ],
            ], self::chatOptions()),
        ]);

        // Send a POST request to the AI API for image generation
        $imageResponse = self::$client->post(self::$baseUrl . self::$imagePath, [
            'headers' => $headers,
            'json' => array_merge([
                'model' => self::$imageModel,
                'prompt' => $prompts['image_prompt'],
                'n' => 1,
                'size' => self::$imageSize,
            ], self::isGptImageModel() ? [] : ['response_format' => 'url']),
        ]);

        // Decode the JSON responses
        $chatResponse = json_decode($chatResponse->getBody()->getContents(), true);
        $imageResponse = json_decode($imageResponse->getBody()->getContents(), true);

        // Combine text insights and image URL
        return [
            'insights' => $chatResponse['choices'],
            'charts' => self::isGptImageModel() ? self::withUrls($imageResponse) : $imageResponse['data'],
        ];
    }

    /**
     * Get the length and sampling options the chat model accepts.
     *
     * OpenAI's reasoning models (GPT-5 and later, o-series) reject max_tokens,
     * and accept a temperature only when reasoning is off. Every other model,
     * including local ones, gets the options it always got.
     *
     * @return array
     */
    protected static function chatOptions(): array
    {
        // Values set in .env are strings, but the API expects numbers
        $maxTokens = is_numeric(self::$maxTokens) ? (int) self::$maxTokens : self::$maxTokens;
        $temperature = is_numeric(self::$temperature) ? (float) self::$temperature : self::$temperature;

        if (!preg_match('/^(gpt-([5-9]|\d{2,})|o\d)/', (string) self::$chatModel)) {
            return ['max_tokens' => $maxTokens, 'temperature' => $temperature];
        }

        $options = ['max_completion_tokens' => $maxTokens];

        if (self::$reasoningEffort) {
            $options['reasoning_effort'] = self::$reasoningEffort;
        }

        if (self::$reasoningEffort === 'none') {
            $options['temperature'] = $temperature;
        }

        return $options;
    }

    /**
     * Check if the image model is one of OpenAI's GPT Image models.
     *
     * @return bool
     */
    protected static function isGptImageModel(): bool
    {
        return str_starts_with((string) self::$imageModel, 'gpt-image');
    }

    /**
     * Give every image a URL.
     *
     * GPT Image models return the image itself instead of a link to it, so it
     * is exposed as a data URI, which works anywhere an image URL does in HTML.
     *
     * @param array $imageResponse The decoded response of the image API.
     * @return array The images, each with a "url".
     */
    protected static function withUrls(array $imageResponse): array
    {
        return array_map(function ($image) use ($imageResponse) {
            if (empty($image['url']) && !empty($image['b64_json'])) {
                $format = $imageResponse['output_format'] ?? 'png';
                $image['url'] = "data:image/$format;base64," . $image['b64_json'];
                unset($image['b64_json']);
            }

            return $image;
        }, $imageResponse['data']);
    }
}
