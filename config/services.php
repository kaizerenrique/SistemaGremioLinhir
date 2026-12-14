<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'discord' => [    
        'client_id' => env('DISCORD_CLIENT_ID'),  
        'client_secret' => env('DISCORD_CLIENT_SECRET'),  
        'redirect' => env('DISCORD_REDIRECT_URI'),
        'redirect_api' => env('DISCORD_REDIRECT_URI_API'),
        
        // optional
        'allow_gif_avatars' => (bool)env('DISCORD_AVATAR_GIF', true),
        'avatar_default_extension' => env('DISCORD_EXTENSION_DEFAULT', 'png'), // only pick from jpg, png, webp

        'bot_token' => env('DISCORD_BOT_TOKEN'),
        'servidor_discord_linhir' => env('DISCORD_SERVER_LINHIR_TOKEN'),
        // Notificaciones en discord para el blog de noticias
        'blog_webhook' => env('DISCORD_BLOG_WEBHOOK_URL'),
        'blog_mention' => env('DISCORD_BLOG_MENTION', '@everyone'),
        //rol para el bot de tareas
        'officer_role_id' => env('DISCORD_OFFICER_ROLE_ID'),
        //reportes de batalla
        'battle_report_channel' => env('DISCORD_BATTLE_REPORT_CHANNEL_ID'),
    ],

    'blogger' => [
        'key' => env('BLOGGER_API_KEY'),
        'blog_id' => env('BLOGGER_BLOG_ID'),        
    ],

    'albionkit' => [
        'base_url' => env('ALBIONKIT_BASE_URL', 'https://api.albionkit.com/v1'),
        'region' => env('ALBIONKIT_REGION', 'west'),
        'pricing_enabled' => (bool) env('ALBIONKIT_PRICING_ENABLED', true),
    ],

];
