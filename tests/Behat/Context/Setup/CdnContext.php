<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 */

namespace CORS\Bundle\CdnBundle\Tests\Behat\Context\Setup;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnApi;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnHttpFake;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\GoogleServiceAccount;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioCdnConfiguration;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioEnvironment;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioFiles;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\TablePairs;

/**
 * What a project sets up for the CDN integration: Pimcore's selection (CDN_PROVIDER, CDN_BASE_URL,
 * CDN_IMAGE_OPTIMIZER), the credentials the bundle and the SDKs read from the environment, and a `cors_cdn`
 * configuration. Also what the CDN APIs answer (the fake network, CdnHttpFake).
 */
final class CdnContext implements Context
{
    public function __construct(
        private ScenarioEnvironment $environment,
        private ScenarioCdnConfiguration $configuration,
        private ScenarioFiles $files,
        private CdnHttpFake $http,
        private GoogleServiceAccount $googleServiceAccount,
    ) {
    }

    #[Given('the environment variables are:')]
    public function theEnvironmentVariablesAre(TableNode $table): void
    {
        foreach (TablePairs::of($table) as $name => $value) {
            $this->environment->set($name, $value);
        }
    }

    #[Given('the environment variable :name is not set')]
    public function theEnvironmentVariableIsNotSet(string $name): void
    {
        $this->environment->set($name, null);
    }

    #[Given('the CDN provider is :provider')]
    public function theCdnProviderIs(string $provider): void
    {
        $this->environment->set('CDN_PROVIDER', $provider);
    }

    #[Given('no CDN provider is selected')]
    public function noCdnProviderIsSelected(): void
    {
        $this->environment->set('CDN_PROVIDER', '');
    }

    #[Given('the CDN base URL is :url')]
    public function theCdnBaseUrlIs(string $url): void
    {
        $this->environment->set('CDN_BASE_URL', $url);
    }

    #[Given('the image optimizer is :optimizer')]
    public function theImageOptimizerIs(string $optimizer): void
    {
        $this->environment->set('CDN_IMAGE_OPTIMIZER', $optimizer);
    }

    #[Given('the bundle is configured with:')]
    public function theBundleIsConfiguredWith(PyStringNode $yaml): void
    {
        $this->configuration->configure($yaml->getRaw());
    }

    #[Given('the Application Default Credentials are the key of the service account :email')]
    public function theApplicationDefaultCredentialsAreTheKeyOfTheServiceAccount(string $email): void
    {
        $this->environment->set('GOOGLE_APPLICATION_CREDENTIALS', $this->googleServiceAccount->createKeyFile($email));
    }

    #[Given('GOOGLE_APPLICATION_CREDENTIALS points to a file that does not exist')]
    public function googleApplicationCredentialsPointsToAFileThatDoesNotExist(): void
    {
        $this->environment->set('GOOGLE_APPLICATION_CREDENTIALS', $this->files->path('missing-key.json'));
    }

    #[Given('the AWS credentials are the access key :accessKey with the secret :secret')]
    public function theAwsCredentialsAre(string $accessKey, string $secret): void
    {
        $this->environment->set('AWS_ACCESS_KEY_ID', $accessKey);
        $this->environment->set('AWS_SECRET_ACCESS_KEY', $secret);
    }

    #[Given('/^' . CdnApi::PATTERN . ' answers the next (?:(\d+) )?requests? with status (\d+)$/')]
    public function answersTheNextRequestsWithStatus(string $api, string $times, int $status): void
    {
        $this->http->answerNext(CdnApi::host($api), '' === $times ? 1 : (int) $times, $status);
    }

    #[Given('/^' . CdnApi::PATTERN . ' answers the next (?:(\d+) )?requests? with status (\d+) and the body:$/')]
    public function answersTheNextRequestsWithStatusAndTheBody(string $api, string $times, int $status, PyStringNode $body): void
    {
        $this->http->answerNext(CdnApi::host($api), '' === $times ? 1 : (int) $times, $status, $body->getRaw(), ['Content-Type' => self::contentType($body->getRaw())]);
    }

    #[Given('/^' . CdnApi::PATTERN . ' answers every request with status (\d+)$/')]
    public function answersEveryRequestWithStatus(string $api, int $status): void
    {
        $this->http->answerAlways(CdnApi::host($api), $status);
    }

    #[Given('/^' . CdnApi::PATTERN . ' answers every request with status (\d+) and the body:$/')]
    public function answersEveryRequestWithStatusAndTheBody(string $api, int $status, PyStringNode $body): void
    {
        $this->http->answerAlways(CdnApi::host($api), $status, $body->getRaw(), ['Content-Type' => self::contentType($body->getRaw())]);
    }

    #[Given('/^the next (?:(\d+) )?requests? to ' . CdnApi::PATTERN . ' times? out$/')]
    public function theNextRequestsTimeOut(string $times, string $api): void
    {
        $this->http->timeOutNext(CdnApi::host($api), '' === $times ? 1 : (int) $times);
    }

    private static function contentType(string $body): string
    {
        return str_starts_with(ltrim($body), '<') ? 'text/xml' : 'application/json';
    }
}
