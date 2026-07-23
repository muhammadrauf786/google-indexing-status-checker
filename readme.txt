=== Google Index Status Tracker ===
Contributors:       yourusername
Tags:               seo, google, index, search console, indexing
Requires at least:  6.0
Tested up to:       6.5
Requires PHP:       8.0
Stable tag:         1.0.0
License:            GPLv2 or later
License URI:        https://www.gnu.org/licenses/gpl-2.0.html

WordPress dashboard ke andar har post aur page ka Google indexing status dikhata hai — bina Search Console khola.

== Description ==

**Google Index Status Tracker** aapko directly WordPress admin dashboard se har post aur page ki Google indexing status check karne ki suvidha deta hai.

= Core Features =

* **Google Search Console Integration** — Service Account JSON upload, property URL, connection test
* **Index Status Column** — Posts aur Pages list me Indexed ✅ / Not Indexed ❌ / Pending ⏱️ column
* **Manual Check Now** — Har post row me aur post editor me ek-click check
* **Bulk Status Checker** — Multiple posts select karke ek saath queue me add karo
* **Automatic Background Checks** — WP Cron ke zariye hourly / 6-hourly / daily / weekly
* **Post Editor Meta Box** — Coverage state, canonical URL, last checked time
* **Dashboard Widget** — Donut chart, trend line chart, API usage bar
* **Filter Links** — Indexed / Not Indexed / Pending / Error ke filter
* **API Quota Protection** — 24-hour cooldown, daily limit, queue batching, 429 backoff

= Supported Status Values =

* ✅ Indexed
* ❌ Not Indexed
* ⚠️ Crawled Not Indexed
* ⏳ Discovered Not Indexed
* 🔴 Error
* ⏱️ Pending Check

= Setup =

1. Plugin install karein aur activate karein
2. Google Cloud Console me Service Account banayein aur Search Console ka access dein
3. Plugin Settings me JSON file upload karein
4. Search Console property URL enter karein (format: `sc-domain:example.com`)
5. Test Connection button dabayein
6. Auto Check enable karein ya manually Check Now use karein

= Requirements =

* WordPress 6.0+
* PHP 8.0+
* Google Search Console verified property
* Google Service Account with Search Console read access

== Installation ==

1. Plugin zip upload karo **Plugins → Add New → Upload Plugin**
2. Activate karo
3. **Index Status → Settings** me jao
4. Service Account JSON upload karo aur property set karo

== Frequently Asked Questions ==

= Service Account kaise banayein? =

Google Cloud Console → APIs & Services → Credentials → Create Credentials → Service Account. Phir Search Console me us email ko property ka reader access dein.

= WP Cron reliable nahi hai mere site pe? =

Low traffic sites ke liye real cron set karo:
`*/5 * * * * wget -q -O - https://yoursite.com/wp-cron.php?doing_wp_cron > /dev/null 2>&1`

= Kitni URLs daily check ho sakti hain? =

Google Search Console URL Inspection API ka default limit 2,000 requests/day hai. Plugin default me 1,900 use karta hai (buffer ke saath).

= Kya Custom Post Types supported hain? =

Haan! Settings me Post Types section me apne CPTs select karo.

== Screenshots ==

1. Dashboard widget with donut chart and trend line
2. Posts list with Index Status column and Check Now button
3. Post editor meta box
4. Settings page — General tab
5. Settings page — Tools tab with queue management

== Changelog ==

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.0 =
First release. Please configure your Service Account after activation.
