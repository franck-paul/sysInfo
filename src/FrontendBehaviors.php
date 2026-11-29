<?php

/**
 * @brief sysInfo, a plugin for Dotclear 2
 *
 * @package Dotclear
 * @subpackage Plugins
 *
 * @author Franck Paul
 *
 * @copyright Franck Paul contact@open-time.net
 * @copyright GPL-2.0 https://www.gnu.org/licenses/gpl-2.0.html
 */
declare(strict_types=1);

namespace Dotclear\Plugin\sysInfo;

use Autoloader;
use Dotclear\App;
use Dotclear\Database\Profiler;
use Dotclear\Helper\Container\Container;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\Html\Form\Btn;
use Dotclear\Helper\Html\Form\Details;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Link;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Strong;
use Dotclear\Helper\Html\Form\Summary;
use Dotclear\Helper\Html\Form\Table;
use Dotclear\Helper\Html\Form\Tbody;
use Dotclear\Helper\Html\Form\Td;
use Dotclear\Helper\Html\Form\Text;
use Dotclear\Helper\Html\Form\Th;
use Dotclear\Helper\Html\Form\Thead;
use Dotclear\Helper\Html\Form\Tr;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Network\Http;

class FrontendBehaviors
{
    protected static function checkAdminConnected(): bool
    {
        if (App::auth()->isSuperAdmin()) {
            return true;
        }

        return App::auth()->check(App::auth()->makePermissions([App::auth()::PERMISSION_ADMIN]), App::blog()->id());
    }

    public static function publicHeadContent(): string
    {
        $settings = My::settings();

        if ($settings->getBool('public_debug', false)
            && ($settings->getBool('public_debug_adminonly', false) ? static::checkAdminConnected() : true)
        ) {
            echo My::cssLoad('frontend.css');
        }

        return '';
    }

    public static function publicAfterDocument(): string
    {
        $settings = My::settings();

        if ($settings->getBool('public_debug', false)
            && ($settings->getBool('public_debug_adminonly', false) ? static::checkAdminConnected() : true)
            && App::frontend()->context()->content_type === 'text/html'
        ) {
            echo static::debugButton();
            echo static::debugInfo();
        }

        return '';
    }

    /**
     * Ensures that Xdebug stack trace is available based on Xdebug version.
     *
     * Idea taken from developer bishopb at https://github.com/rollbar/rollbar-php
     *
     *  xdebug configuration:
     *
     *  zend_extension = /.../xdebug.so
     *
     *  xdebug.auto_trace = On
     *  xdebug.trace_format = 0
     *  xdebug.trace_options = 1
     *  xdebug.show_mem_delta = On
     *  xdebug.profiler_enable = 0
     *  xdebug.profiler_enable_trigger = 1
     *  xdebug.profiler_output_dir = /tmp
     *  xdebug.profiler_append = 0
     *  xdebug.profiler_output_name = timestamp
     */
    private static function isXdebugStackAvailable(): bool
    {
        if (!function_exists('xdebug_get_function_stack')) {
            return false;
        }

        // check for Xdebug being installed to ensure origin of xdebug_get_function_stack()
        $version = phpversion('xdebug');
        if ($version === false) {
            return false;
        }

        // Xdebug 2 and prior
        if (version_compare($version, '3.0.0', '<')) {
            return true;
        }

        // Xdebug 3 and later, proper mode is required
        $xdebug = ini_get('xdebug.mode');

        return $xdebug === false ? false : str_contains($xdebug, 'develop');
    }

    protected static function debugButton(): string
    {
        return (new Btn('debug-btn', 'ⓘ'))
            ->title('Debug information')
            ->popovertarget('debug')
            ->class('debug-anchor')
        ->render();
    }

    /**
     * Get HTML code of debug information
     */
    protected static function debugInfo(): string
    {
        $items = [];

        $items[] = (new Para())
            ->items([
                (new Text(null, 'Memory: usage = ')),
                (new Strong(Files::size(memory_get_usage()))),
                (new Text(null, ' - peak = ')),
                (new Strong(Files::size(memory_get_peak_usage()))),
            ]);

        if (self::isXdebugStackAvailable()
            && function_exists('xdebug_time_index')
            && function_exists('xdebug_get_profiler_filename')
        ) {
            $items[] = (new Para())
                ->items([
                    (new Text(null, 'Elapsed time = ')),
                    (new Strong((string) \xdebug_time_index())),
                    (new Text(null, ' seconds')),
                ]);

            $prof_file = \xdebug_get_profiler_filename();
            if ($prof_file !== '') {
                $items[] = (new Para())
                    ->items([
                        (new Text(null, 'Profiler file : ' . \xdebug_get_profiler_filename())),
                    ]);
            } else {
                $prof_url = Http::getSelfURI();
                $prof_url .= str_contains($prof_url, '?') ? '&' : '?';
                $prof_url .= 'XDEBUG_PROFILE';

                $items[] = (new Para())
                    ->items([
                        (new Link())
                            ->href(Html::escapeURL($prof_url))
                            ->text('Trigger profiler'),
                    ]);
            }
        } else {
            $start    = App::config()->startTime();
            $end      = microtime(true);
            $duration = (int) (($end - $start) * 1000); // in milliseconds

            $items[] = (new Para())
                ->items([
                    (new Text(null, 'Page construction time (without asynchronous/secondary HTTP requests) = ')),
                    (new Strong(sprintf('%d ms', $duration))),
                ]);
        }

        $exclude     = ['_COOKIE', '_ENV', '_FILES', '_GET', '_POST', '_REQUEST', '_SERVER', '_SESSION'];
        $global_vars = array_diff(array_keys($GLOBALS), $exclude);
        sort($global_vars);
        $vars = array_map(fn (int|string $var): string => (new Strong((string) $var))->render(), $global_vars);

        if ($vars !== []) {
            $items[] = (new Para())
                ->items([
                    (new Text(null, 'Global vars (Dotclear only): ' . implode(', ', $vars))),
                ]);
        }

        $items[] = (new Para())
            ->items([
                (new Text(null, 'Autoloader: requests = ')),
                (new Strong((string) Autoloader::me()->getRequestsCount())),
                (new Text(null, ' - loads = ')),
                (new Strong((string) Autoloader::me()->getLoadsCount())),
            ]);

        $items[] = (new Para())
            ->items([
                (new Text(null, 'Factories: requests = ')),
                (new Strong((string) Container::getRequestsCount())),
                (new Text(null, ' - loads = ')),
                (new Strong((string) Container::getLoadsCount())),
            ]);

        if (Profiler::isEnabled()) {
            $items[] = (new Para())
                ->items([
                    (new Text(null, 'Database: queries = ')),
                    (new Strong((string) Profiler::getCount())),
                    (new Text(null, ' - duplicated = ')),
                    (new Strong((string) Profiler::getDuplicatesCount())),
                    (new Text(null, ' - time = ')),
                    (new Strong(sprintf('%.1f ms', Profiler::getTime() * 1000.0))),
                ]);

            $rows = [];
            foreach (array_slice(Profiler::getQueries(), 0, 50) as $query) {
                $rows[] = (new Tr())
                    ->cols([
                        (new Td())->class('count')->text(sprintf('%.1f', $query['time'] * 1000.0)),
                        (new Td())->class('count')->text((string) $query['count']),
                        (new Td())->class('count')->text((string) $query['rows']),
                        (new Td())->text(Html::escapeHTML($query['sql'])),
                        (new Td())->text(Html::escapeHTML($query['origin'] === '' ? $query['caller'] : $query['origin'] . ' (' . $query['caller'] . ')')),
                    ]);
            }

            if ($rows !== []) {
                $items[] = (new Details())
                    ->summary(new Summary('Database queries (50 slowest)'))
                    ->items([
                        (new Table())
                            ->thead((new Thead())
                                ->rows([
                                    (new Tr())
                                        ->cols([
                                            (new Th())->class('debug')->text('ms'),
                                            (new Th())->class('debug')->text('Calls'),
                                            (new Th())->class('debug')->text('Rows'),
                                            (new Th())->class('debug')->text('Query'),
                                            (new Th())->class('debug')->text('From'),
                                        ]),
                                ]))
                            ->tbody((new Tbody())
                                ->rows($rows)),
                    ]);
            }
        }

        return (new Div())
            ->popover('hint')
            ->id('debug')
            ->items([
                (new Div())
                    ->items($items),
            ])
        ->render();
    }
}
