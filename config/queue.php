<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue supports a variety of backends via a single, unified
    | API, giving you convenient access to each backend using identical
    | syntax for each. The default queue connection is defined below.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection options for every queue backend
    | used by your application. An example configuration is provided for
    | each backend supported by Laravel. You're also free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
            'after_commit' => false,
        ],

        // Dedicated connection for report queries; shares the existing MySQL jobs table.
        'reportes' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => 'reportes',
            'retry_after' => 360,
            'after_commit' => false,
        ],

        // Independent queue for Google Ads synchronization and token refresh jobs.
        'google_ads' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => 'google-ads',
            'retry_after' => 360,
            'after_commit' => false,
        ],

        'advertising' => [
            'driver' => 'database',
            'connection' => null,
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => 'advertising',
            'retry_after' => 300,
            'after_commit' => true,
        ],

        'gohighlevel_sync' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => 'gohighlevel_sync_jobs',
            'queue' => 'gohighlevel-sync',
            'retry_after' => (int) env('GOHIGHLEVEL_SYNC_RETRY_AFTER', 3700),
            'after_commit' => false,
        ],

        'meta_ad_account_subscriptions' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('META_AD_ACCOUNT_SUBSCRIPTION_QUEUE_TABLE', 'meta_ad_account_subscription_jobs'),
            'queue' => env('META_AD_ACCOUNT_SUBSCRIPTION_QUEUE', 'meta-ad-account-subscriptions'),
            'retry_after' => (int) env('META_AD_ACCOUNT_SUBSCRIPTION_RETRY_AFTER', 3700),
            'after_commit' => false,
        ],

        'meta_page_subscriptions' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('META_PAGE_SUBSCRIPTION_QUEUE_TABLE', 'meta_page_subscription_jobs'),
            'queue' => env('META_PAGE_SUBSCRIPTION_QUEUE', 'meta-page-subscriptions'),
            'retry_after' => (int) env('META_PAGE_SUBSCRIPTION_RETRY_AFTER', 3700),
            'after_commit' => false,
        ],

        'meta_whatsapp_subscriptions' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => 'meta_whatsapp_subscription_jobs',
            'queue' => 'meta-whatsapp-subscriptions',
            'retry_after' => 3700,
            'after_commit' => false,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => env('BEANSTALKD_QUEUE_HOST', 'localhost'),
            'queue' => env('BEANSTALKD_QUEUE', 'default'),
            'retry_after' => (int) env('BEANSTALKD_QUEUE_RETRY_AFTER', 90),
            'block_for' => 0,
            'after_commit' => false,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_QUEUE_CONNECTION', 'default'),
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => (int) env('REDIS_QUEUE_RETRY_AFTER', 90),
            'block_for' => null,
            'after_commit' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control how and where failed jobs are stored. Laravel ships with
    | support for storing failed jobs in a simple file or in a database.
    |
    | Supported drivers: "database-uuids", "dynamodb", "file", "null"
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'failed_jobs',
    ],

];
