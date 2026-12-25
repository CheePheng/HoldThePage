<?php

namespace App\Providers;

use App\Ai\AiBreaker;
use App\Ai\AiService;
use App\Checking\Checker;
use App\Checking\Checks;
use App\Checking\HiddenMistakes;
use App\Desk\Desk;
use App\Jobs\Middleware\KeepTheJob;
use App\Pictures\ImagesApi;
use App\Pictures\Looker;
use App\Pictures\Painter;
use App\Pictures\VisionChat;
use App\Publishing\HttpPress;
use App\Publishing\Press;
use App\Support\BrowserHttp;
use App\Support\BrowserWorker;
use App\Watching\Probes;
use App\Watching\Watcher;
use App\Writing\ChatWriter;
use App\Writing\Writer;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ConnectionInterface::class, fn (Application $app) => $app->make('db')->connection());

        $this->app->singleton(Desk::class, fn (Application $app) => new Desk(
            $app->make(ConnectionInterface::class),
            $app->make(Dispatcher::class),
            // The end tells two workers apart, so a long name loses its beginning.
            substr(getenv('WORKER_NAME') ?: gethostname().'-'.getmypid(), -40),
            config('desk.deaths'),
            // A worker has a page to itself until the queue gives its job to a second one. That one must not come too early, so
            // this is two seconds less: the queue counts in whole seconds, and the page was taken a moment after its job.
            max(0, self::retryAfter() - 2),
        ));

        $this->app->bind(AiBreaker::class, fn (Application $app) => new AiBreaker(
            $app->make('cache')->store(),
            config('desk.ai.failures_before_pause'),
            config('desk.ai.pause'),
            config('desk.ai.longest_pause'),
        ));

        $this->app->singleton(AiService::class, fn (Application $app) => new AiService(
            $app->make(Factory::class), config('desk.ai.url'), config('desk.ai.key'), config('desk.ai.timeout'),
        ));
        $this->app->bind(Writer::class, fn (Application $app) => new ChatWriter($app->make(AiService::class), config('desk.ai.model')));
        $this->app->bind(HiddenMistakes::class, fn (Application $app) => new HiddenMistakes($app->make(AiService::class), config('desk.ai.model')));
        $this->app->bind(Painter::class, fn (Application $app) => new ImagesApi($app->make(AiService::class), config('desk.pictures.model')));
        $this->app->bind(Looker::class, fn (Application $app) => new VisionChat(
            $app->make(AiService::class), config('desk.pictures.eyes'), config('desk.pictures.look_timeout'),
        ));

        $this->app->bind(Press::class, fn (Application $app) => new HttpPress(
            $app->make(Factory::class),
            config('desk.press.url'),
            config('desk.press.key'),
        ));

        // From exact to vague: the first check to mark a word keeps it.
        $this->app->bind(Checker::class, fn (Application $app) => new Checker([
            'leftovers' => new Checks\Leftovers,
            'contact' => new Checks\ContactDetails,
            'prices' => new Checks\Prices,
            'hours' => new Checks\Hours,
            'machines' => new Checks\Machines,
            'numbers' => new Checks\OtherNumbers,
            'denied' => new Checks\Denied,
            'offers' => new Checks\Offers,
            'nearby' => new Checks\Nearby,
            'cat' => new Checks\Cat,
            'names' => new Checks\Names,
            'extras' => new Checks\Extras,
            'promises' => new Checks\Promises,
            'copies' => $app->make(Checks\Copies::class),
            'basics' => new Checks\Basics,
            'story' => new Checks\OwnLine,
            'wording' => new Checks\Wording,
        ], config('desk.pass_score')));

        $this->app->when(KeepTheJob::class)->needs('$after')->give(self::retryAfter(...));
        $this->app->when(Checks\Copies::class)->needs('$limit')->giveConfig('desk.alike_limit');

        $this->app->singleton(Watcher::class, fn (Application $app) => new Watcher([
            'names' => $app->make(Probes\Names::class),
            'registration' => $app->make(Probes\Registration::class),
            'certificate' => $app->make(Probes\Certificate::class),
            'browser' => $app->make(Probes\Browser::class),
        ]));

        if (config('desk.transport') === 'browser') {
            $this->app->singleton(Factory::class, fn (Application $app) => new BrowserHttp($app->make(Events::class)));
            $this->app->extend('queue.worker', fn (mixed $worker, Application $app) => new BrowserWorker(
                $app->make('queue'), $app->make('events'), $app->make(ExceptionHandler::class), fn () => false,
            ));
        }
    }

    public function boot(): void
    {
        // Loading a relation row by row (N+1), or reading a column that wasn't loaded, is an error while developing.
        Model::shouldBeStrict(! $this->app->isProduction());
        JsonResource::withoutWrapping();
        // Pages are paged by the time they changed. Without the milliseconds, a cursor skips those of the same second.
        Carbon::setToStringFormat('Y-m-d H:i:s.v');
    }

    /** Seconds after which the queue gives a job to another worker. */
    private static function retryAfter(): int
    {
        return (int) config('queue.connections.'.config('queue.default').'.retry_after');
    }
}
