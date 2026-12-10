# HetrixTools Monitoring for Vito Deploy

This VitoDeploy plugin links existing servers to HetrixTools uptime monitors and refreshes their status and resource metrics every five minutes. Open a server’s **Features → HetrixTools Monitoring → View monitoring** action to see availability, uptime percentage, CPU, RAM, disk usage, network receive and transmit rates, swap, I/O wait, load averages, and the latest hour of available samples.

## Screenshots

Captured in VitoDeploy. Server identifiers, timestamps, and a private mount path are redacted.

### Monitoring overview

Availability, uptime and recent CPU, memory, disk, and network activity.

![HetrixTools monitoring dashboard showing availability and resource charts](docs/screenshots/monitoring.jpg)

### Server sizing

Seven-day usage percentiles, data coverage, and a storage breakdown that keeps remote mounts separate from the root filesystem.

![Seven-day server sizing report showing CPU, memory and swap metrics, data coverage, and storage by mount](docs/screenshots/server-sizing.jpg)

### Disk metrics

Per-mount usage, capacity, and read/write throughput.

![Disk table showing used and available space and read/write throughput for each mount](docs/screenshots/disk-metrics.jpg)

## Requirements

- VitoDeploy 4.3.0 with its normal scheduler, queue worker, and persistent Laravel cache.
- A HetrixTools API v3 key and an existing uptime monitor for each server you want to link. [HetrixTools API keys](https://docs.hetrixtools.com/api-key/)
- The HetrixTools server monitoring agent linked to each monitor that should report resource usage. Uptime status is available for monitors without an agent. [Agent installation guide](https://docs.hetrixtools.com/install-the-hetrixtools-server-monitor-agent/)

## Install

1. Open **Admin → Plugins → Install from GitHub** and enter https://github.com/cp6/VitoDeploy-HetrixTools-Plugin.
2. Install the latest release, then enable **HetrixTools Monitoring** under **Installed**.

### Manual installation

1. Copy this checkout’s PHP files and its `assets` and `views` directories into `app/Vito/Plugins/Cp6/VitoDeployHetrixToolsPlugin` under the VitoDeploy application. The directory must contain `Plugin.php` directly. For the official Docker image, the full path is `/var/www/html/app/Vito/Plugins/Cp6/VitoDeployHetrixToolsPlugin` inside the mounted plugins volume.
2. In VitoDeploy, open **Admin → Plugins → Discover** and install **HetrixTools Monitoring**. Under **Installed**, enable the plugin. [VitoDeploy plugin guide](https://vitodeploy.com/docs/plugins)

To update an existing installation, replace the plugin files in the same directory.

## Configure in VitoDeploy

1. Sign in as a VitoDeploy administrator and open **Admin → Plugins → Installed**. Select **Configure** next to the enabled **HetrixTools Monitoring** plugin. The button comes with the plugin on VitoDeploy 4.3.0. You can also follow **HetrixTools settings** from the server monitoring dashboard or open `/admin/plugins/hetrixtools` directly.
2. Choose a VitoDeploy project and paste its HetrixTools API v3 key. Scope the key to that project’s monitors and allow **Get Uptime Monitors** and **Get Server Agent Metrics**. [HetrixTools API key scope](https://docs.hetrixtools.com/api-key-scope/)
3. Leave automatic IP matching enabled or enter monitor IDs for individual servers. Select **Save settings**. The key is encrypted and the field stays blank on future edits. Leave it blank to keep the existing key.
4. Select **Sync now** to queue a sync, or wait for the next scheduled sync. Open a server’s **Features → HetrixTools Monitoring → View monitoring** to see the results.

Automatic matching uses a unique public IP. It compares the VitoDeploy server address with a Ping, Service, or SMTP monitor’s IP target, or with the source IP of a server-agent heartbeat monitor. Specify an explicit monitor ID for a hostname, web monitor, private IP, shared IP, or ambiguous match. Find the monitor ID in the v3 uptime monitor list. [HetrixTools API Explorer](https://hetrixtools.com/dashboard/api-explorer/), [v3 API reference](https://docs.hetrixtools.com/api/v3/)

## Server sizing reports

Open a linked server's monitoring page and select **7 days** or **30 days** under **Server sizing**. The seven-day report uses one-minute readings and shows the highest observed minute. The 30-day report uses hourly averages, so its highest hourly average can hide short spikes. Both show the median, 95th percentile and coverage for CPU, RAM, swap, I/O wait and steal. Missing readings aren't treated as zero. RAM and swap estimates use the latest reported capacities.

The report is generated on demand using the existing metrics permission, cached per server and period, and covers up to the most recent completed UTC hour. You don't need to wait for VitoDeploy to collect a new week of samples if HetrixTools already has the history.

The storage table is the latest snapshot, not historical per-mount usage. It lists mounts individually and does not combine them. To label known remote mounts, edit **Remote mounts** under the appropriate server in HetrixTools settings using one exact mount path per line. Untagged non-root mounts are unclassified; verify what's local and leave room for staging and growth before migrating.

## Configure from a file

For automated provisioning, create `storage/app/hetrixtools.json` in VitoDeploy’s persistent storage. Give the account running VitoDeploy read access and restrict access to the file. Use numeric VitoDeploy project IDs as keys under `projects`, and map server IDs to 32-character monitor IDs under `monitors`. The example links server 42 explicitly and enables automatic matching for other servers in project 1.

~~~json
{
  "projects": {
    "1": {
      "token": "replace-with-your-hetrixtools-v3-api-key",
      "auto_match": true,
      "monitors": {
        "42": "1234567890abcdef1234567890abcdef"
      },
      "remote_mounts": {
        "42": ["/mnt/hdd"]
      }
    }
  }
}
~~~

Existing file-based settings work in the admin form. Saving through the form encrypts the file’s keys using VitoDeploy’s application key. Keep both the settings file and application key when moving the configuration to another instance.

## Sync from the command line

Run either command from the VitoDeploy application directory. Use the second to sync one project.

~~~sh
php artisan hetrixtools:sync
php artisan hetrixtools:sync --project=1
~~~

On Docker Compose, run `docker compose exec vito php artisan hetrixtools:sync`, substituting your Compose service name if needed. VitoDeploy’s scheduler subsequently runs the sync every five minutes.

Open the dashboard from the server’s Features screen or go directly to `/servers/{server-id}/hetrixtools` on your VitoDeploy instance. VitoDeploy users who can view a linked server can see its monitoring data. The dashboard shows when the data was synced, flags stale readings, and retains the last successful data during a temporary API failure. Snapshots expire after seven days. HetrixTools supplies up to 60 one-minute samples per monitor and reports network throughput in bytes per second.

Run the sizing calculation regression tests with `php tests/sizing.php` from the plugin checkout.

Disable or uninstall the plugin under **Admin → Plugins** to stop syncing. Remove the project from `storage/app/hetrixtools.json` to disconnect it and revoke its API key in HetrixTools if the key is no longer in use.
