# 🤖 Task Reward Bot — Complete Hosting Guide

---

## 📁 File Structure (Puri File List)

```
telebot_php/
│
├── bot.php                ← Main bot (sabse important file)
├── webhook_setup.php      ← Webhook register karne ke liye (1 baar use karo)
├── status.php             ← Bot ka dashboard / health check
├── .htaccess              ← Apache security rules
├── nginx.conf             ← Nginx server config (VPS ke liye)
│
└── data/                  ← Sabhi data files yahan store honge
    ├── .htaccess          ← Data folder ko protect karta hai
    ├── users_data.json    ← Sabhi users ka data
    ├── bot_data.json      ← Tasks, withdrawal requests, settings
    ├── blocked_users.json ← Blocked users list
    ├── activity_log.json  ← Activity log
    ├── task_submissions.json ← Task submissions
    ├── admin_state.json   ← Admin panel state
    ├── pending_referrals.json ← Pending referrals
    └── backups/           ← Auto backup folder
```

---

## ⚙️ SETUP SE PEHLE YEH KARO

### Step 1: bot.php mein apni details daalo

`bot.php` file kholo aur top par yeh change karo:

```php
define('BOT_TOKEN',    'APNA_BOT_TOKEN_YAHAN');   // BotFather se milega
define('ADMIN_ID',     1234567890);                // Apna Telegram User ID
define('ADMIN_IDS',    [1234567890]);              // Admin IDs list
define('BOT_USERNAME', 'ApnaBotUsername');         // @username without @
```

**Apna Telegram ID kaise milega?**
> [@userinfobot](https://t.me/userinfobot) ko `/start` bhejo — woh aapka ID batayega

**Bot Token kaise milega?**
> [@BotFather](https://t.me/BotFather) ko `/newbot` bhejo

---

# 🆓 FREE HOSTING OPTIONS

---

## Option 1: 000webhost (Bilkul Free)

**✅ Features:** Free, PHP support, HTTPS included  
**❌ Limitations:** Slow, 1GB storage, sleep mode ho sakta hai

### Steps:
1. **Register:** https://www.000webhost.com → Sign up free
2. **Create Website** → Ek new website banao
3. **File Manager** → `public_html` folder mein upload karo:
   - `bot.php`
   - `webhook_setup.php`
   - `status.php`
   - `.htaccess`
   - `data/` folder (saari files ke saath)
4. **data/ folder permissions:** Right click → `chmod 755`
5. **Webhook set karo:** Browser mein kholo:
   ```
   https://yoursite.000webhostapp.com/webhook_setup.php?action=set
   ```
6. **Bot test karo:** Telegram mein `/start` bhejo

---

## Option 2: InfinityFree (Free + Better)

**✅ Features:** Free, PHP 8.x, unlimited bandwidth, HTTPS  
**❌ Limitations:** Execution time limit, no cron jobs

### Steps:
1. **Register:** https://www.infinityfree.net → Sign up
2. **Create Account** → New hosting account banao
3. **Control Panel** → File Manager → `htdocs` folder
4. Saari files upload karo (same as above)
5. Webhook register karo:
   ```
   https://yoursite.epizy.com/webhook_setup.php?action=set
   ```

---

## Option 3: Netlify + PHP (via Vercel alternative)

PHP ke liye Vercel directly support nahi karta.  
**Recommendation:** Iske bajaye Render ya Railway use karo (neeche dekho).

---

## Option 4: Render.com (FREE — Best Free Option ✅)

**✅ Features:** Free tier, HTTPS, no sleep (agar web service hai), PHP via Docker  
**❌ Limitations:** PHP ke liye Docker setup karna padega

### Steps:
1. **Register:** https://render.com
2. **New → Web Service**
3. GitHub repo se connect karo
4. Ya **Static Site** ke bajaye **Docker** use karo with PHP image

**Dockerfile (banao):**
```dockerfile
FROM php:8.2-apache
COPY . /var/www/html/
RUN mkdir -p /var/www/html/data/backups \
    && chmod -R 777 /var/www/html/data
EXPOSE 80
```

---

## Option 5: Railway.app (FREE — Easiest ✅)

**✅ Features:** $5 free credit/month, PHP support, HTTPS automatic  
**Best option for beginners!**

### Steps:
1. **Register:** https://railway.app
2. **New Project → Deploy from GitHub**
3. Ya **New Project → Empty Project → Add Service → PHP**
4. `Procfile` banao:
   ```
   web: php -S 0.0.0.0:$PORT
   ```
5. Saari files GitHub repo mein daalo
6. Railway automatically deploy karega
7. Railway ka URL milega: `https://yourapp.railway.app`
8. Webhook set karo:
   ```
   https://yourapp.railway.app/webhook_setup.php?action=set
   ```

---

# 💰 PAID HOSTING OPTIONS

---

## Option A: Shared Hosting — Hostinger (Sabse Sasta Paid)

**💰 Cost:** ~₹79/month (India)  
**✅ Features:** PHP 8.x, HTTPS, cPanel, Fast, 24/7 online guaranteed

### Steps:
1. **Buy:** https://hostinger.in → Hatchling Plan (~₹79/month)
2. **cPanel** → **File Manager** → `public_html`
3. Saari files upload karo
4. **SSL Certificate:** cPanel → SSL/TLS → Free Let's Encrypt
5. Webhook set karo
6. **UptimeRobot** se monitor karo (free)

---

## Option B: VPS — DigitalOcean / Vultr / Linode

**💰 Cost:** $4-6/month (~₹330-500/month)  
**✅ Features:** Full control, 24/7, fast, can run multiple bots

### Steps (Ubuntu 22.04):

```bash
# Server update karo
sudo apt update && sudo apt upgrade -y

# PHP + Apache install karo
sudo apt install php8.1 php8.1-curl apache2 -y

# Bot files copy karo
sudo mkdir -p /var/www/telebot
sudo cp -r * /var/www/telebot/
sudo chown -R www-data:www-data /var/www/telebot/data/
sudo chmod -R 755 /var/www/telebot/data/

# Free SSL (Let's Encrypt)
sudo apt install certbot python3-certbot-apache -y
sudo certbot --apache -d yourdomain.com

# Apache enable karo
sudo a2ensite telebot.conf
sudo systemctl restart apache2
```

**Apache Config** (`/etc/apache2/sites-available/telebot.conf`):
```apache
<VirtualHost *:80>
    ServerName yourdomain.com
    DocumentRoot /var/www/telebot
    <Directory /var/www/telebot>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

---

## Option C: Cloudways (Best Managed Hosting)

**💰 Cost:** $10/month  
**✅ Features:** Auto backup, CDN, easy scaling, PHP 8.x

---

# 📊 COMPARISON TABLE

| Platform | Cost | Speed | Uptime | PHP | Best For |
|----------|------|-------|--------|-----|----------|
| 000webhost | FREE | Slow | 95% | ✅ | Testing only |
| InfinityFree | FREE | Medium | 97% | ✅ | Small bots |
| Railway.app | FREE ($5 credit) | Fast | 99% | ✅ | **Best free option** |
| Hostinger Shared | ₹79/month | Fast | 99.9% | ✅ | **Best budget paid** |
| DigitalOcean VPS | $4/month | Very Fast | 99.99% | ✅ | Multiple bots |
| Cloudways | $10/month | Very Fast | 99.99% | ✅ | Professional |

---

# 🔄 24/7 ONLINE RAKHNE KE LIYE — UPTIMEROBOT

Kisi bhi hosting par bot ke online rehne ke liye **UptimeRobot** use karo:

1. **Register:** https://uptimerobot.com (FREE)
2. **Add New Monitor:**
   - Monitor Type: **HTTP(s)**
   - Friendly Name: `My Telegram Bot`
   - URL: `https://yourdomain.com/status.php?format=json`
   - Monitoring Interval: **5 minutes**
3. **Save** → UptimeRobot har 5 min mein ping karega
4. Agar bot down ho, email/SMS alert milega

---

# 🚀 FINAL CHECKLIST

```
□ bot.php mein BOT_TOKEN, ADMIN_ID daala?
□ Files server par upload ki?
□ data/ folder writable hai? (chmod 755)
□ webhook_setup.php se webhook register kiya?
□ Bot ko /start bheja aur response aaya?
□ UptimeRobot se monitoring setup ki?
□ webhook_setup.php DELETE kar diya? (Security!)
□ status.php check kiya?
```

---

# ❓ COMMON ERRORS & SOLUTIONS

| Error | Solution |
|-------|----------|
| Bot reply nahi kar raha | Webhook sahi set hai? `webhook_setup.php?action=info` check karo |
| "Permission Denied" | `chmod 755 data/` run karo |
| "data/ not writable" | Hosting panel mein folder permissions check karo |
| Webhook set nahi ho raha | Domain par HTTPS hai? Telegram sirf HTTPS accept karta hai |
| Admin panel kaam nahi karta | `ADMIN_ID` sahi set hai? |

---

## 📞 Support

Koi bhi problem aaye toh in files check karo:
- `data/activity_log.json` — Recent activity
- `status.php` — Bot ka dashboard
- Hosting ka **Error Log** (cPanel → Error Logs)
