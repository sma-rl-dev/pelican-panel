<?php

namespace Database\Seeders;

use App\Enums\ServerState;
use App\Models\Allocation;
use App\Models\Database;
use App\Models\DatabaseHost;
use App\Models\Egg;
use App\Models\EggVariable;
use App\Models\Node;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Models\Subuser;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Deterministic tester-env baseline seed for pelican-panel (panel-side only,
 * no Wings daemon). All names, emails, IPs, ports, crons and statuses are
 * fixed; re-running updates the same rows (lookup by unique natural keys).
 *
 * Theme: a small game-hosting company ("PixelForge Hosting") running
 * Minecraft + Node.js servers for customers across two regions.
 */
class TesterEnvSeeder extends Seeder
{
    public const PASSWORD = 'Tester-env-Password-123';

    public function run(): void
    {
        Role::getRootAdmin();

        $users = $this->seedUsers();
        $nodes = $this->seedNodes();
        $this->seedAllocations($nodes);
        $eggs = $this->seedEggs();
        $servers = $this->seedServers($users, $nodes, $eggs);
        $this->seedSchedules($servers);
        $this->seedSubusers($users, $servers);
        $this->seedDatabaseHost($nodes, $servers);
        Role::firstOrCreate(['name' => 'Support Agent', 'guard_name' => Role::DEFAULT_GUARD_NAME]);
    }

    /** @return array<string, User> */
    private function seedUsers(): array
    {
        $make = function (string $email, string $username, bool $admin, string $uuid): User {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'username' => $username,
                    'password' => Hash::make(self::PASSWORD),
                    'language' => 'en',
                ]
            );
            if (empty($user->uuid)) {
                $user->forceFill(['uuid' => $uuid])->save();
            }
            if ($admin) {
                $user->syncRoles(Role::getRootAdmin());
            }

            return $user->fresh();
        };

        return [
            'ops' => $make('ops.manager@example.com', 'opsmanager', true, '11111111-1111-4111-8111-111111111111'),
            'alex' => $make('alex.carter@example.com', 'alexcarter', false, '22222222-2222-4222-8222-222222222222'),
            'priya' => $make('priya.nair@example.com', 'priyanair', false, '33333333-3333-4333-8333-333333333333'),
            'sam' => $make('sam.reyes@example.com', 'samreyes', false, '44444444-4444-4444-8444-444444444444'),
        ];
    }

    /** @return array<string, Node> */
    private function seedNodes(): array
    {
        $make = function (string $name, string $fqdn, int $memory, int $disk, int $cpu, string $description): Node {
            return Node::updateOrCreate(
                ['name' => $name],
                [
                    'fqdn' => $fqdn,
                    'scheme' => 'http',
                    'public' => true,
                    'behind_proxy' => false,
                    'memory' => $memory,
                    'memory_overallocate' => 0,
                    'disk' => $disk,
                    'disk_overallocate' => 0,
                    'cpu' => $cpu,
                    'cpu_overallocate' => 0,
                    'upload_size' => 100,
                    'daemon_listen' => 8080,
                    'daemon_connect' => 8080,
                    'daemon_sftp' => 2022,
                    'daemon_base' => '/var/lib/panel/volumes',
                    'maintenance_mode' => false,
                    'description' => $description,
                ]
            );
        };

        return [
            'eu' => $make('EU Central', 'wings-eu1.example.internal', 16384, 102400, 800, 'Primary Frankfurt game region.'),
            'us' => $make('US East', 'wings-us1.example.internal', 8192, 51200, 400, 'Secondary Ashburn region for North-American customers.'),
        ];
    }

    /** @param array<string, Node> $nodes */
    private function seedAllocations(array $nodes): void
    {
        $allocs = [
            'eu' => [['10.20.30.11', 25565], ['10.20.30.11', 25566], ['10.20.30.11', 25567]],
            'us' => [['10.40.50.21', 25565], ['10.40.50.21', 25566], ['10.40.50.21', 8080]],
        ];
        foreach ($allocs as $key => $list) {
            foreach ($list as [$ip, $port]) {
                Allocation::updateOrCreate(
                    ['node_id' => $nodes[$key]->id, 'ip' => $ip, 'port' => $port],
                    ['notes' => null, 'is_locked' => false, 'show_port' => true]
                );
            }
        }
    }

    /** @return array<string, Egg> */
    private function seedEggs(): array
    {
        $mc = Egg::updateOrCreate(
            ['uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
            [
                'name' => 'Minecraft Java',
                'author' => 'support@pixelforge.example',
                'description' => 'Minecraft Java Edition server with Paper support.',
                'docker_images' => ['ghcr.io/pelican-eggs/minecraft:java-21'],
                'startup_commands' => ['java -Xms128M -XX:MaxRAMPercentage=95.0 -jar server.jar nogui'],
                'config_stop' => 'stop',
                'config_startup' => json_encode(['done' => 'Done (', 'userInteraction' => []]),
                'config_logs' => json_encode(['custom' => false, 'location' => 'logs/latest.log']),
                'config_files' => json_encode(['server.properties' => ['parser' => 'properties', 'find' => ['server-ip' => '0.0.0.0', 'server-port' => '{{server.build.default.port}}']]]),
                'tags' => ['minecraft', 'java'],
            ]
        );
        EggVariable::updateOrCreate(
            ['egg_id' => $mc->id, 'env_variable' => 'SERVER_JARFILE'],
            [
                'name' => 'Server Jar File',
                'description' => 'The name of the server jarfile to run the server with.',
                'default_value' => 'server.jar',
                'user_viewable' => true,
                'user_editable' => true,
                'rules' => ['required', 'string', 'max:255'],
                'sort' => 1,
            ]
        );
        EggVariable::updateOrCreate(
            ['egg_id' => $mc->id, 'env_variable' => 'MAX_MEMORY'],
            [
                'name' => 'Max Memory',
                'description' => 'Maximum amount of memory the JVM may use, in megabytes.',
                'default_value' => '1024',
                'user_viewable' => true,
                'user_editable' => true,
                'rules' => ['required', 'numeric', 'min:128'],
                'sort' => 2,
            ]
        );

        $node = Egg::updateOrCreate(
            ['uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            [
                'name' => 'Node.js App',
                'author' => 'support@pixelforge.example',
                'description' => 'Generic Node.js 22 application hosting egg.',
                'docker_images' => ['ghcr.io/pelican-eggs/nodejs:22'],
                'startup_commands' => ['node index.js'],
                'config_stop' => '^C',
                'config_startup' => json_encode(['done' => 'listening on', 'userInteraction' => []]),
                'config_logs' => json_encode(['custom' => false, 'location' => 'logs/latest.log']),
                'config_files' => json_encode([]),
                'tags' => ['nodejs', 'generic'],
            ]
        );
        EggVariable::updateOrCreate(
            ['egg_id' => $node->id, 'env_variable' => 'STARTUP_FILE'],
            [
                'name' => 'Startup File',
                'description' => 'Entry point file started by node.',
                'default_value' => 'index.js',
                'user_viewable' => true,
                'user_editable' => true,
                'rules' => ['required', 'string', 'max:255'],
                'sort' => 1,
            ]
        );

        return ['mc' => $mc, 'node' => $node];
    }

    /**
     * @param array<string, User> $users
     * @param array<string, Node> $nodes
     * @param array<string, Egg> $eggs
     * @return array<string, Server>
     */
    private function seedServers(array $users, array $nodes, array $eggs): array
    {
        $make = function (
            string $uuid,
            string $uuidShort,
            string $name,
            string $description,
            User $owner,
            Node $node,
            Egg $egg,
            string $ip,
            int $port,
            ?ServerState $status,
            array $env
        ): Server {
            $allocation = Allocation::where('node_id', $node->id)
                ->where('ip', $ip)->where('port', $port)->firstOrFail();

            $server = Server::updateOrCreate(
                ['uuid' => $uuid],
                [
                    'uuid_short' => $uuidShort,
                    'owner_id' => $owner->id,
                    'node_id' => $node->id,
                    'allocation_id' => $allocation->id,
                    'egg_id' => $egg->id,
                    'name' => $name,
                    'description' => $description,
                    'status' => $status?->value,
                    'memory' => 2048,
                    'swap' => 0,
                    'disk' => 10240,
                    'io' => 500,
                    'cpu' => 100,
                    'threads' => null,
                    'oom_killer' => false,
                    'startup' => $egg->startup_commands[0],
                    'image' => $egg->docker_images[0],
                    'allocation_limit' => 2,
                    'database_limit' => 2,
                    'backup_limit' => 3,
                    'skip_scripts' => true,
                ]
            );
            $server->forceFill(['installed_at' => '2026-11-01 12:00:00'])->save();
            $allocation->update(['server_id' => $server->id]);

            foreach ($env as $envName => $value) {
                $variable = EggVariable::where('egg_id', $egg->id)->where('env_variable', $envName)->first();
                if ($variable) {
                    ServerVariable::updateOrCreate(
                        ['server_id' => $server->id, 'variable_id' => $variable->id],
                        ['variable_value' => $value]
                    );
                }
            }

            return $server->fresh();
        };

        return [
            'smp' => $make('c0ffee00-c0ff-4c0f-8c0f-c0ffee000001', 'a1b2c3d4', 'Survival SMP', 'Flagship community survival server, season 4.', $users['alex'], $nodes['eu'], $eggs['mc'], '10.20.30.11', 25565, null, ['SERVER_JARFILE' => 'server.jar', 'MAX_MEMORY' => '2048']),
            'creative' => $make('c0ffee00-c0ff-4c0f-8c0f-c0ffee000002', 'e5f6a7b8', 'Creative Plots', 'Creative world with plot claims for builders.', $users['alex'], $nodes['eu'], $eggs['mc'], '10.20.30.11', 25566, null, ['SERVER_JARFILE' => 'server.jar', 'MAX_MEMORY' => '1024']),
            'api' => $make('c0ffee00-c0ff-4c0f-8c0f-c0ffee000003', 'c9d0e1f2', 'Node API Backend', 'Customer dashboard API backing service.', $users['priya'], $nodes['us'], $eggs['node'], '10.40.50.21', 8080, null, ['STARTUP_FILE' => 'index.js']),
            'lobby' => $make('c0ffee00-c0ff-4c0f-8c0f-c0ffee000004', 'a3b4c5d6', 'Suspended Lobby', 'Old minigame lobby, suspended for unpaid invoice #INV-2041.', $users['priya'], $nodes['us'], $eggs['mc'], '10.40.50.21', 25565, ServerState::Suspended, ['SERVER_JARFILE' => 'server.jar', 'MAX_MEMORY' => '1024']),
        ];
    }

    /** @param array<string, Server> $servers */
    private function seedSchedules(array $servers): void
    {
        $nightly = Schedule::updateOrCreate(
            ['server_id' => $servers['smp']->id, 'name' => 'Nightly Restart'],
            [
                'cron_minute' => '0',
                'cron_hour' => '4',
                'cron_day_of_month' => '*',
                'cron_month' => '*',
                'cron_day_of_week' => '*',
                'timezone' => 'UTC',
                'is_active' => true,
                'is_processing' => false,
                'only_when_online' => true,
                'last_run_at' => '2026-11-25 04:00:00',
            ]
        );
        Task::updateOrCreate(
            ['schedule_id' => $nightly->id, 'sequence_id' => 1],
            ['action' => 'command', 'payload' => 'say Server restarting in 60 seconds!', 'time_offset' => 0]
        );
        Task::updateOrCreate(
            ['schedule_id' => $nightly->id, 'sequence_id' => 2],
            ['action' => 'power', 'payload' => 'restart', 'time_offset' => 60]
        );

        $backup = Schedule::updateOrCreate(
            ['server_id' => $servers['api']->id, 'name' => 'Weekly Backup'],
            [
                'cron_minute' => '30',
                'cron_hour' => '2',
                'cron_day_of_month' => '*',
                'cron_month' => '*',
                'cron_day_of_week' => '0',
                'timezone' => 'America/New_York',
                'is_active' => false,
                'is_processing' => false,
                'only_when_online' => false,
                'last_run_at' => '2026-11-23 02:30:00',
            ]
        );
        Task::updateOrCreate(
            ['schedule_id' => $backup->id, 'sequence_id' => 1],
            ['action' => 'backup', 'payload' => '', 'time_offset' => 0]
        );
    }

    /**
     * @param array<string, User> $users
     * @param array<string, Server> $servers
     */
    private function seedSubusers(array $users, array $servers): void
    {
        Subuser::updateOrCreate(
            ['server_id' => $servers['smp']->id, 'user_id' => $users['priya']->id],
            ['permissions' => ['websocket.connect', 'control.console', 'control.start', 'control.stop', 'schedule.read']]
        );
        Subuser::updateOrCreate(
            ['server_id' => $servers['creative']->id, 'user_id' => $users['sam']->id],
            ['permissions' => ['websocket.connect', 'control.console', 'file.read', 'file.read-content']]
        );
    }

    /**
     * @param array<string, Node> $nodes
     * @param array<string, Server> $servers
     */
    private function seedDatabaseHost(array $nodes, array $servers): void
    {
        $host = DatabaseHost::updateOrCreate(
            ['name' => 'Shared MySQL'],
            [
                'host' => 'mysql.internal',
                'port' => 3306,
                'username' => 'panel_provisioner',
                'password' => 'provisioner-secret',
                'max_databases' => 100,
            ]
        );
        $host->nodes()->syncWithoutDetaching([$nodes['eu']->id, $nodes['us']->id]);

        Database::updateOrCreate(
            ['server_id' => $servers['smp']->id, 'database' => 's48_survival'],
            [
                'database_host_id' => $host->id,
                'username' => 'u48_survival',
                'remote' => '%',
                'password' => 'db-secret-smp',
                'max_connections' => 20,
            ]
        );
    }
}
