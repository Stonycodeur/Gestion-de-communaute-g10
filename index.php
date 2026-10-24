<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php'; 

// Génération d'un token CSRF s'il n'existe pas
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmtSet = $pdo->query("SELECT * FROM settings LIMIT 1");
$siteSettings = $stmtSet->fetch();

$siteTitle = htmlspecialchars($siteSettings['site_title'] ?? 'G10 International Community');
$welcomeTitle = htmlspecialchars($siteSettings['welcome_title'] ?? 'Rejoignez la Plateforme Internationale');
$welcomeDesc = htmlspecialchars($siteSettings['welcome_desc'] ?? 'Partagez, collaborez et évoluez ensemble au sein de vos branches locales.');

$stmtPlans = $pdo->query("SELECT p.*, c.symbol as currency_symbol FROM plans p LEFT JOIN currencies c ON p.currency_id = c.id ORDER BY p.id ASC");
$allPlans = $stmtPlans->fetchAll();

$stmtMethods = $pdo->query("SELECT * FROM payment_methods ORDER BY id ASC");
$transferMethods = $stmtMethods->fetchAll();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='25' fill='%233157c9'/><text x='50%' y='62%' font-family='sans-serif' font-size='42' font-weight='900' fill='white' dominant-baseline='middle' text-anchor='middle'>G10</text></svg>">
  <title><?= $siteTitle ?></title>
  <style>
    :root {
      --bg:#f4f7fb; --surface:#fff; --surface-2:#edf2f8; --ink:#17233a;
      --muted:#65748b; --faint:#93a0b2; --line:#dce5ef; --primary:#3157c9;
      --primary-2:#263e91; --primary-soft:#e8edff; --cyan:#16a9bb;
      --cyan-soft:#e2f7f7; --coral:#e66c5d; --amber:#c68a35;
      --shadow:0 16px 42px rgba(30,56,94,.08); --shadow-sm:0 7px 20px rgba(30,56,94,.08);
    }
    .night {
      --bg:#121b2d; --surface:#1c2940; --surface-2:#24344d; --ink:#f1f5fb;
      --muted:#b6c4d9; --faint:#8294ae; --line:#30425c; --primary:#87a4ff;
      --primary-2:#b6c6ff; --primary-soft:#283a6a; --cyan:#59d0d4;
      --cyan-soft:#173d4a; --coral:#ff9c8d; --amber:#edbb68;
      --shadow:0 17px 42px rgba(0,0,0,.28); --shadow-sm:0 7px 20px rgba(0,0,0,.24);
    }
    *{box-sizing:border-box} html{scroll-behavior:smooth}
    body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.45 "DM Sans","Segoe UI",Arial,sans-serif}
    button,input,select,textarea{font:inherit} button{cursor:pointer}
    button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:3px solid color-mix(in srgb,var(--cyan) 45%,transparent);outline-offset:2px}
    button[disabled]{cursor:not-allowed;opacity:.55}
    .app{min-height:100vh;background:var(--bg);color:var(--ink);transition:background .3s,color .3s}
    .shell{display:grid;grid-template-columns:246px minmax(0,1fr);min-height:100vh}
    .sidebar{position:sticky;top:0;height:100vh;padding:26px 15px 20px;background:var(--surface);border-right:1px solid var(--line);display:flex;flex-direction:column;z-index:20;overflow-y:auto;}
    .brand{display:flex;align-items:center;gap:11px;padding:0 12px 24px;color:var(--ink);text-decoration:none;flex-shrink:0;}
    .brand-mark{display:grid;place-items:center;width:37px;height:37px;border-radius:12px;background:linear-gradient(145deg,#4068dc,#23afbb);color:#fff;font:800 12px "Courier New";box-shadow:0 8px 18px #3157c940}
    .brand strong{display:block;font:700 17px "Courier New";letter-spacing:-.08em}.brand small{display:block;margin-top:4px;color:var(--faint);font:700 10px "Courier New";letter-spacing:.13em;text-transform:uppercase}
    .nav-title,.eyebrow{color:var(--faint);font:700 10px "Courier New";letter-spacing:.13em;text-transform:uppercase}
    .nav-title{padding:0 14px 10px}.nav{display:grid;gap:4px;flex-shrink:0;}.nav button,.mobile-nav button{border:0;background:transparent;color:var(--muted)}
    .nav button{display:flex;align-items:center;gap:11px;width:100%;padding:11px 13px;border-radius:12px;text-align:left;transition:.2s}
    .nav button:hover{background:var(--surface-2);color:var(--ink);transform:translateX(2px)}.nav button.active{background:var(--primary-soft);color:var(--primary-2);font-weight:700}
    .nav button b{margin-left:auto;min-width:20px;padding:2px 5px;border-radius:99px;background:var(--coral);color:#fff;font:700 10px "Courier New";text-align:center}
    .sidebar-spacer{flex:1;min-height:20px;}.verified{padding:14px;border:1px solid var(--line);border-radius:15px;background:var(--surface-2);font-size:12px;flex-shrink:0;}.verified strong{display:block;margin:8px 0 4px}.verified p{margin:0;color:var(--muted);font-size:11px}
    .user-mini{display:flex;align-items:center;gap:10px;margin-top:18px;padding:16px 8px 0;border-top:1px solid var(--line);flex-shrink:0;}.user-mini>div:nth-child(2){min-width:0;flex:1}.user-mini strong,.user-mini span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.user-mini strong{font-size:12px}.user-mini span{margin-top:3px;color:var(--faint);font-size:10px}
    .avatar{width:38px;height:38px;border-radius:50%;object-fit:cover;background:linear-gradient(145deg,var(--primary),var(--cyan));color:#fff;display:grid;place-items:center;font-weight:800;font-size:11px;flex:none}.avatar.large{width:58px;height:58px}.avatar img{width:100%;height:100%;border-radius:inherit;object-fit:cover}
    .main{min-width:0}.topbar{position:sticky;top:0;z-index:15;display:flex;align-items:center;justify-content:space-between;gap:18px;height:76px;padding:0 clamp(20px,4vw,57px);border-bottom:1px solid var(--line);background:color-mix(in srgb,var(--bg) 90%,transparent);backdrop-filter:blur(18px)}
    .search{display:flex;align-items:center;gap:9px;width:100%;max-width:410px;padding:10px 13px;border:1px solid var(--line);border-radius:11px;background:var(--surface);color:var(--faint)}.search input{width:100%;min-width:0;border:0;outline:0;background:transparent;color:var(--ink)}.search kbd{padding:0 5px;border:1px solid var(--line);border-radius:5px;color:var(--faint);font:10px/18px "Courier New"}
    .top-actions{display:flex;align-items:center;gap:9px}.icon-btn{display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border:1px solid var(--line);border-radius:10px;background:var(--surface);color:var(--muted);font-size:17px}.icon-btn:hover{border-color:var(--primary);color:var(--primary)}.notification-dot{position:absolute;width:8px;height:8px;margin:-22px 0 0 19px;border:2px solid var(--bg);border-radius:50%;background:var(--coral)}
    .content{max-width:1480px;margin:0 auto;padding:46px clamp(20px,4vw,57px) 80px}.welcome{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:34px}.welcome h1{margin:9px 0;font-size:clamp(29px,3vw,42px);line-height:1.1;letter-spacing:-.06em}.welcome p{margin:0;color:var(--muted)}.welcome-aside{color:var(--muted);font-size:12px}.card{border:1px solid var(--line);border-radius:18px;background:var(--surface);box-shadow:var(--shadow-sm);margin-bottom:20px;}.panel{padding:20px} .grid{display:grid;gap:17px}
    .metrics{grid-template-columns:1.4fr repeat(3,1fr);margin-bottom:36px}.metric{position:relative;min-height:135px;padding:20px;overflow:hidden}.metric:after{content:"";position:absolute;right:-36px;top:-55px;width:126px;height:126px;border:1px solid #ffffff2e;border-radius:50%}.metric.primary{color:#fff;background:linear-gradient(135deg,var(--primary-2),var(--primary))}.metric .metric-icon{font-size:19px;color:var(--primary)}.metric.primary .metric-icon,.metric.primary small,.metric.primary span{color:#d7e1ff}.metric strong{display:block;margin-top:14px;font-size:28px;letter-spacing:-.06em}.metric span,.metric small{display:block}.metric span{margin-top:3px;color:var(--muted);font-size:12px}.metric small{margin-top:12px;color:var(--cyan);font-size:11px;font-weight:700}
    .columns{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(270px,.8fr);gap:17px;align-items:start}.section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:15px}.section-head h2,.section-head h3{margin:3px 0 0;font-size:18px;letter-spacing:-.04em}.section-head button{border:0;background:none;color:var(--primary);font-weight:700;font-size:12px}
    .quick-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin-bottom:17px}.quick{padding:14px;border:1px solid var(--line);border-radius:14px;background:var(--surface);color:var(--ink);text-align:left}.quick:hover{border-color:var(--primary);background:var(--primary-soft)}.quick b{display:block;margin-bottom:5px;font-size:19px}.quick span{font-weight:700;font-size:12px}
    .notice{padding:15px;border:1px solid #edbb6845;border-radius:15px;background:#edbb6814;margin-bottom:17px}.notice strong{display:block;color:var(--amber);font-size:12px;text-transform:uppercase}.notice-item{padding:9px 0 0 10px;border-left:2px solid var(--amber);font-size:12px}.notice-item p{margin:0}.notice-item p+p{margin-top:3px;color:var(--muted)}
    form{display:grid;gap:12px}.field{display:grid;gap:6px}.field label{font-size:11px;font-weight:700;color:var(--muted)}.field input,.field select,.field textarea,.composer textarea{width:100%;padding:11px 12px;border:1px solid var(--line);border-radius:11px;background:var(--surface);color:var(--ink);outline:0}.field textarea,.composer textarea{min-height:100px;resize:vertical}.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--primary)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 14px;border:1px solid transparent;border-radius:10px;background:var(--surface-2);color:var(--ink);font-weight:700;font-size:12px;transition:.2s;text-decoration:none}.btn:hover{transform:translateY(-1px)}.btn.primary{background:var(--primary);color:#fff}.btn.cyan{background:var(--cyan);color:#fff}.btn.coral{background:var(--coral);color:#fff}.btn.ghost{border-color:var(--line);background:var(--surface);color:var(--muted)}.btn.danger{background:#c84f5d;color:#fff}.btn.full{width:100%}
    .btn-row{display:flex;align-items:center;justify-content:flex-end;gap:9px;flex-wrap:wrap}.muted{color:var(--muted)}.faint{color:var(--faint)}.empty{padding:28px 15px;border:1px dashed var(--line);border-radius:13px;color:var(--muted);text-align:center;font-size:12px}.loading{color:var(--muted);font-size:12px}
    .composer{display:grid;gap:11px}.post{padding:18px;margin-top:12px}.post-head{display:flex;align-items:center;gap:10px}.post-head>div:nth-child(2){min-width:0;flex:1}.post-head strong,.post-head span{display:block}.post-head strong{font-size:13px}.post-head span{margin-top:2px;color:var(--faint);font-size:11px}.post-menu{border:0;background:none;color:var(--faint);font-size:18px}.post-body{margin:16px 0;white-space:pre-wrap;font-size:14px}.post-foot{display:flex;gap:14px;padding-top:12px;border-top:1px solid var(--line)}.post-action{border:0;background:none;color:var(--muted);font-size:12px}.post-action.active{color:var(--coral);font-weight:700}
    .list{display:grid;gap:10px}.list-item{display:flex;align-items:center;gap:11px;padding:13px;border:1px solid var(--line);border-radius:13px;background:var(--surface);text-align:left;text-decoration:none;color:inherit}.list-item:hover{border-color:var(--primary)}.list-item>div:nth-child(2){min-width:0;flex:1}.list-item strong,.list-item span{display:block}.list-item strong{font-size:13px}.list-item span{color:var(--muted);font-size:11px}.list-item small{color:var(--faint);font-size:10px}
    .tabs{display:flex;gap:6px;overflow:auto;padding-bottom:3px;margin-bottom:14px}.tabs button{white-space:nowrap;padding:9px 12px;border:1px solid var(--line);border-radius:9px;background:var(--surface);color:var(--muted);font-size:11px;font-weight:700}.tabs button.active{border-color:var(--primary);background:var(--primary-soft);color:var(--primary-2)}
    .chat-shell{display:grid;grid-template-rows:auto auto 1fr auto;min-height:620px;overflow:hidden}.chat-head{display:flex;align-items:center;justify-content:space-between;padding:14px 17px;background:linear-gradient(110deg,var(--primary-2),var(--primary));color:#fff}.chat-head h2{margin:0;font-size:15px}.chat-list{padding:13px;overflow:auto}.chat-messages{padding:15px;background:var(--surface-2);overflow:auto;display:grid;align-content:start;gap:9px;min-height:380px}.message{display:flex}.message.me{justify-content:flex-end}.bubble{max-width:min(76%,560px);padding:10px 12px;border-radius:13px;background:var(--surface);box-shadow:var(--shadow-sm);font-size:12px}.message.me .bubble{background:var(--primary-soft)}.bubble small{display:block;margin-top:5px;color:var(--faint);font-size:9px;text-align:right}.chat-compose{display:flex;gap:8px;padding:12px;border-top:1px solid var(--line);background:var(--surface)}.chat-compose input{min-width:0;flex:1;padding:10px 13px;border:1px solid var(--line);border-radius:99px;background:var(--surface);color:var(--ink)}.recording{display:flex;align-items:center;justify-content:space-between;flex:1;padding:10px 13px;border-radius:99px;background:#c84f5d20;color:#c84f5d;font-size:12px;font-weight:700}
    .story-row{display:flex;gap:14px;padding:14px;overflow:auto}.story{width:60px;flex:none;border:0;background:transparent;color:var(--muted);font-size:10px}.story .avatar{margin:auto;border:2px solid var(--cyan)}.story.add .avatar{border:2px dashed var(--cyan);background:transparent;color:var(--cyan);font-size:22px}.story span{display:block;margin-top:5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .profile-card{padding:22px;color:#fff;border-radius:22px;background:linear-gradient(135deg,var(--primary-2),var(--primary));box-shadow:var(--shadow);display:flex;justify-content:space-between;gap:20px}.profile-card h2{margin:6px 0 2px;font-size:18px}.profile-card p{margin:0;color:#d7e1ff;font-size:11px}.profile-mark{font:900 22px "Courier New";font-style:italic}.progress{height:8px;overflow:hidden;border-radius:99px;background:var(--surface-2)}.progress i{display:block;height:100%;background:var(--cyan)}
    .auth-wrap{min-height:100vh;display:grid;place-items:center;padding:24px}.auth-card{width:min(100%,520px);padding:30px;border-radius:24px;background:var(--surface);box-shadow:var(--shadow);border:1px solid var(--line)}.auth-brand{text-align:center;margin-bottom:28px}.auth-brand .brand-mark{margin:0 auto 13px}.auth-brand h1{margin:0;font-size:28px;letter-spacing:-.06em}.auth-brand p{margin:8px 0 0;color:var(--muted);font-size:13px}.auth-switch{display:flex;margin-bottom:20px;border-bottom:1px solid var(--line)}.auth-switch button{flex:1;padding:11px;border:0;border-bottom:2px solid transparent;background:none;color:var(--muted);font-weight:700}.auth-switch button.active{border-color:var(--primary);color:var(--primary)}.plan{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px;border:1px solid var(--line);border-radius:12px;cursor:pointer;margin-bottom:8px}.plan:has(input:checked),.plan.selected{border-color:var(--primary);background:var(--primary-soft)}.plan p{margin:0}.plan strong{display:block;color:var(--primary)}.plan small{color:var(--muted)}.plan-price{font-weight:900;white-space:nowrap}.theme-fab{position:fixed;right:22px;bottom:22px;z-index:60;width:44px;height:44px;border:0;border-radius:50%;background:var(--coral);color:#fff;box-shadow:var(--shadow);font-size:18px}.toast{position:fixed;left:50%;bottom:25px;z-index:80;max-width:min(90vw,480px);padding:12px 16px;border-radius:12px;background:var(--ink);color:var(--bg);box-shadow:var(--shadow);transform:translate(-50%,20px);opacity:0;pointer-events:none;transition:.25s;font-size:12px}.toast.show{transform:translate(-50%,0);opacity:1}.modal-backdrop{position:fixed;inset:0;z-index:70;display:grid;place-items:center;padding:20px;background:#08111dcc}.modal{width:min(100%,570px);max-height:90vh;overflow:auto;padding:22px;border:1px solid var(--line);border-radius:19px;background:var(--surface);color:var(--ink);box-shadow:var(--shadow)}.modal-head{display:flex;justify-content:space-between;gap:10px;align-items:center}.modal-head h2{margin:0;font-size:18px}.close{border:0;background:none;color:var(--muted);font-size:22px}
    .svg-icon { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; vertical-align: middle; flex-shrink: 0; }
    .mobile-nav{display:none}
    @media(max-width:1000px){.shell{grid-template-columns:82px 1fr}.sidebar{padding-inline:10px}.brand{padding-inline:7px}.brand>div:last-child,.nav-title,.nav button span:not(.svg-icon),.verified,.user-mini>div:nth-child(2){display:none}.nav button{justify-content:center;padding:13px}.nav button b{position:absolute;margin:0 0 27px 28px}.user-mini{justify-content:center}.metrics{grid-template-columns:repeat(2,1fr)}.metric.primary{grid-column:span 2}}
    @media(max-width:720px){.shell{display:block}.sidebar{display:none}.topbar{height:66px;padding:0 14px}.search{max-width:none}.search kbd{display:none}.content{padding:25px 14px 90px}.welcome{display:block}.welcome-aside{margin-top:17px}.metrics{grid-template-columns:1fr 1fr;gap:10px}.metric{min-height:120px;padding:15px}.metric.primary{grid-column:span 2}.columns{display:block}.columns>.card+ .card{margin-top:14px}.quick-grid{grid-template-columns:1fr 1fr}.quick:last-child{grid-column:span 2}.mobile-nav{position:fixed;left:0;right:0;bottom:0;z-index:50;display:flex;justify-content:space-around;padding:7px 3px;border-top:1px solid var(--line);background:color-mix(in srgb,var(--surface) 94%,transparent);backdrop-filter:blur(15px)}.mobile-nav button{display:grid;gap:3px;place-items:center;padding:4px;font-size:9px}.mobile-nav button.active{color:var(--primary);font-weight:800}.mobile-nav i{font-style:normal;font-size:16px}.chat-shell{min-height:calc(100vh - 155px)}.profile-card{display:block}.profile-mark{float:right}.top-actions .icon-btn:first-child{display:none}}
    @media(max-width:460px){.metrics{grid-template-columns:1fr}.metric.primary{grid-column:auto}.auth-card{padding:22px}.btn-row{justify-content:stretch}.btn-row .btn{flex:1}.post-foot{gap:8px}.post-action{font-size:11px}}
  </style>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <script>
    function mainApp() {
        return {
            darkMode: localStorage.getItem('theme') === 'dark',
            step: 'welcome', 
            authMode: 'register',
            csrfToken: '<?= $_SESSION['csrf_token'] ?? '' ?>',
            
            userId: '<?= $_SESSION['user_id'] ?? '' ?>',
            username: '<?= $_SESSION['user_name'] ?? '' ?>',
            status: 'pending_payment',
            verificationLevel: 1,
            isApproved: false,
            history: [],

            geoContinents: [],
            geoCountries: [],
            geoCities: [],
            geoBranches: [],
            
            appTab: 'feed', 
            discussionsSubTab: 'chats',

            feedPosts: [],
            newPostContent: '',

            channels: [],
            activeChannelId: null,
            activeChannelName: 'Salons',
            channelMessages: [],
            newChannelMsg: '',

            groups: [],
            activeGroupId: null,
            activeGroupName: '',
            groupMessages: [],
            newGroupMsg: '',
            newGroupName: '',
            newGroupDesc: '',
            selectedMemberToInvite: '',
            
            members: [],
            activePartnerId: null,
            activePartnerName: '',
            directMessages: [],
            newDirectMsg: '',

            archivedChatIds: [],
            chatWallpaper: 'bg-emerald-50 dark:bg-slate-900',
            readReceipts: true,
            showFloatingDirectory: false,
            showMediaModal: false,
            showAttachmentMenu: false, 
            showThreeDotsMenu: false, 
            showCallModal: false, 
            callType: 'voice',
            callingState: 'Mise en relation...',
            isRecordingVoice: false, 
            voiceNoteDuration: 0,
            voiceNoteTimer: null,
            searchMemberQuery: '',
            chatSearchQuery: '', 
            isSearchingChat: false,
            mutedChats: [],
            ephemeralChats: [],
            groupSettings: {
                onlyAdminsMessage: false,
                onlyAdminsEdit: false
            },
            
            stories: [],
            showStoryViewer: null,
            storyProgress: 0,
            storyTimer: null,
            
            meetings: [],
            events: [],
            documents: [],
            announcements: [],

            polls: [],
            courses: [],
            activeCourse: null,
            courseDetails: { lessons: [], quizzes: [] },
            selectedAnswers: {},
            certificates: [],
            invoices: [],
            tickets: [],
            newTicketSubject: '',
            newTicketMessage: '',
            replyMessage: '',
            activeTicket: null,

            myProfile: {
                first_name: '', last_name: '', display_name: '', phone: '', whatsapp: '',
                profession: '', company: '', linkedin_url: '', biography: '',
                continent_id: '', country_id: '', city_id: '', branch_id: '',
                avatar_url: ''
            },
            
            selectedPlanId: '<?= $allPlans[0]['id'] ?? '' ?>',
            selectedMethodId: '',
            selectedMethodInstructions: '',
            selectedMethodPhone: '',
            imagePreview: null,
            imageSelected: false,

            otpCode: '',
            otpSent: false,
            onboardingLang: 'fr',
            resetEmail: '',
            newPassword: '',
            resetOtp: '',

            toggleTheme() {
                this.darkMode = !this.darkMode;
                localStorage.setItem('theme', this.darkMode ? 'dark' : 'light');
                document.documentElement.classList.toggle('night', this.darkMode);
            },

            init() {
                document.documentElement.classList.toggle('night', this.darkMode);
                this.checkMembershipStatus();
                this.loadGeoStructure();
                
                // Optimisation du polling d'arrière-plan pour synchroniser en temps réel les actions de l'admin
                setInterval(() => { 
                    if (this.step === 'hub') {
                        // Polling ciblé selon la vue active du membre pour éviter la surcharge réseau
                        if (this.appTab === 'discussions') {
                            if (this.discussionsSubTab === 'chats') {
                                this.fetchChannels();
                                this.fetchGroups();
                                this.fetchMembers();
                            } else if (this.discussionsSubTab === 'active_chat') {
                                if (this.activeChannelId) this.fetchChannelMessages();
                                if (this.activeGroupId) this.fetchGroupMessages();
                                if (this.activePartnerId) this.fetchDirectMessages();
                            }
                        } else if (this.appTab === 'feed') {
                            this.fetchFeed();
                        } else if (this.appTab === 'notifications') {
                            this.fetchAnnouncements();
                        }
                    } else if (this.step === 'pending_verification') {
                        // Vérifier automatiquement si l'admin a validé le paiement
                        this.checkMembershipStatus();
                    }
                }, 5000);
            },

            // Validation CSRF utilitaire pour les requêtes POST
            getPostHeaders() {
                return {
                    'X-CSRF-Token': this.csrfToken
                };
            },

            loadGeoStructure() {
                fetch('api.php?action=get_geo_structure')
                .then(r => r.json())
                .then(data => {
                    if (data && data.continents) {
                        this.geoContinents = data.continents;
                        this.geoCountries = data.countries;
                        this.geoCities = data.cities;
                        this.geoBranches = data.branches;
                    } else {
                        this.geoContinents = [];
                        this.geoCountries = [];
                        this.geoCities = [];
                        this.geoBranches = [];
                    }
                })
                .catch(() => {
                    this.geoContinents = [];
                });
            },

            checkMembershipStatus() {
                fetch('api.php?action=get_membership_status')
                .then(r => r.json())
                .then(data => {
                    if (data && data.logged) {
                        this.userId = data.user_id;
                        this.username = data.username;
                        this.status = data.status;
                        this.verificationLevel = data.verification_level;
                        this.isApproved = data.is_approved;
                        this.history = data.history || [];
                        if (this.isApproved) {
                            if (this.step !== 'hub') {
                                this.step = 'hub';
                                this.loadHubData();
                                this.loadMyProfile();
                                this.fetchChatPreferences();
                                this.fetchArchivedChats();
                                this.fetchDbStories();
                            }
                        } else if (this.status === 'pending_approval') {
                            this.step = 'pending_verification';
                        } else {
                            this.step = 'localisation'; 
                        }
                    } else {
                        this.userId = false;
                        this.step = 'welcome';
                    }
                })
                .catch(() => {
                    this.userId = false;
                    this.step = 'welcome';
                });
            },

            loadMyProfile() {
                fetch('api.php?action=get_my_profile')
                .then(r => r.json())
                .then(data => {
                    if(data && !Array.isArray(data) && Object.keys(data).length > 0) {
                        this.myProfile = data;
                    }
                });
            },

            saveProfile() {
                let fd = new FormData();
                Object.keys(this.myProfile).forEach(key => {
                    fd.append(key, this.myProfile[key] || '');
                });
                fetch('api.php?action=update_profile', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        alert('Votre profil international a été enregistré.');
                        this.loadMyProfile();
                    }
                });
            },

            uploadAvatar(e) {
                let file = e.target.files[0];
                if (!file) return;
                let fd = new FormData();
                fd.append('avatar_file', file);
                fetch('api.php?action=upload_avatar', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.myProfile.avatar_url = data.avatar_url;
                        alert('Photo de profil enregistrée avec succès.');
                    } else {
                        alert(data.message);
                    }
                });
            },

            deleteAvatar() {
                if(confirm('Souhaitez-vous supprimer définitivement votre photo de profil ?')) {
                    fetch('api.php?action=delete_avatar', {
                        method: 'POST',
                        headers: this.getPostHeaders()
                    })
                    .then(r => r.json())
                    .then(data => {
                        if(data.success) {
                            this.myProfile.avatar_url = '';
                            alert('Photo de profil supprimée.');
                        }
                    });
                }
            },

            fetchDbStories() {
                fetch('api.php?action=get_db_stories')
                .then(r => r.json())
                .then(data => {
                    this.stories = data.map(st => {
                        return {
                            id: st.id,
                            author: st.author,
                            avatar: st.avatar || '',
                            media: st.media_url || 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=500',
                            content: st.content,
                            viewed: false,
                            time: 'Posté le ' + new Date(st.created_at).toLocaleDateString()
                        };
                    });
                });
            },

            addMockStory() {
                let text = prompt("Saisissez le texte de votre statut d'activité :");
                if(text) {
                    let fd = new FormData();
                    fd.append('content', text);
                    fetch('api.php?action=publish_story', { 
                        method: 'POST', 
                        body: fd,
                        headers: this.getPostHeaders()
                    })
                    .then(r => r.json())
                    .then(data => {
                        if(data.success) {
                            this.fetchDbStories();
                            alert('Statut publié dans la communauté.');
                        }
                    });
                }
            },

            fetchChatPreferences() {
                fetch('api.php?action=get_chat_preferences')
                .then(r => r.json())
                .then(data => {
                    this.readReceipts = !!data.read_receipts;
                    this.chatWallpaper = data.wallpaper;
                });
            },

            saveChatPreferences() {
                let fd = new FormData();
                fd.append('read_receipts', this.readReceipts ? 1 : 0);
                fd.append('wallpaper', this.chatWallpaper);
                fetch('api.php?action=update_chat_preferences', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                });
            },

            fetchArchivedChats() {
                fetch('api.php?action=get_archived_chats')
                .then(r => r.json())
                .then(data => {
                    this.archivedChatIds = data.map(item => item.chat_type + '_' + item.chat_id);
                });
            },

            toggleArchiveChat(id, type) {
                let fd = new FormData();
                fd.append('chat_id', id);
                fd.append('chat_type', type);
                fetch('api.php?action=toggle_archive_chat', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.fetchArchivedChats();
                    }
                });
            },

            exportUserData() {
                window.location.href = 'api.php?action=export_user_data';
            },

            logout() {
                fetch('api.php?action=logout', {
                    method: 'POST',
                    headers: this.getPostHeaders()
                })
                .then(() => {
                    this.userId = false;
                    this.step = 'welcome';
                });
            },

            updateInstructions(e) {
                let selectedOption = e.target.options[e.target.selectedIndex];
                this.selectedMethodInstructions = selectedOption.getAttribute('data-instructions') || '';
                let code = selectedOption.getAttribute('data-code') || '';
                let phone = selectedOption.getAttribute('data-phone') || '';
                this.selectedMethodPhone = phone ? code + ' ' + phone : '';
            },

            previewImage(e) {
                const file = e.target.files[0];
                if (file) {
                    this.imagePreview = URL.createObjectURL(file);
                    this.imageSelected = true;
                }
            },

            removePreview() {
                this.imagePreview = null;
                this.imageSelected = false;
            },
            
            loadHubData() {
                this.fetchFeed();
                this.fetchChannels();
                this.fetchGroups();
                this.fetchMembers();
                this.fetchMeetings();
                this.fetchEvents();
                this.fetchAnnouncements();
                this.fetchDocuments();
                this.fetchPolls();
                this.fetchCourses();
                this.fetchCertificates();
                this.fetchInvoices();
                this.fetchTickets();
            },

            fetchPolls() {
                fetch('api.php?action=get_polls')
                .then(r => r.json())
                .then(data => { this.polls = data; });
            },

            votePoll(pollId, optionId) {
                let fd = new FormData();
                fd.append('poll_id', pollId);
                fd.append('option_id', optionId);
                fetch('api.php?action=submit_vote', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.fetchPolls();
                    } else {
                        alert(data.message);
                    }
                });
            },

            fetchCourses() {
                fetch('api.php?action=get_courses')
                .then(r => r.json())
                .then(data => { this.courses = data; });
            },

            loadCourseDetails(course) {
                this.activeCourse = course;
                fetch('api.php?action=get_course_details&course_id=' + course.id)
                .then(r => r.json())
                .then(data => {
                    this.courseDetails = data;
                    this.selectedAnswers = {};
                });
            },

            submitQuiz() {
                let fd = new FormData();
                fd.append('course_id', this.activeCourse.id);
                Object.keys(this.selectedAnswers).forEach(key => {
                    fd.append('answers[' + key + ']', this.selectedAnswers[key]);
                });
                fetch('api.php?action=submit_quiz', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if (data.passed) {
                        alert('Félicitations ! Vous avez réussi le quiz d\'évaluation (' + data.score + '/' + data.total + '). Votre attestation numérique a été générée.');
                        this.activeCourse = null;
                        this.loadHubData();
                    } else {
                        alert('Score insuffisant (' + data.score + '/' + data.total + '). Veuillez relire les leçons et retenter votre chance.');
                    }
                });
            },

            fetchCertificates() {
                fetch('api.php?action=get_certificates')
                .then(r => r.json())
                .then(data => { this.certificates = data; });
            },

            fetchInvoices() {
                fetch('api.php?action=get_invoices')
                .then(r => r.json())
                .then(data => { this.invoices = data; });
            },

            fetchTickets() {
                fetch('api.php?action=get_tickets')
                .then(r => r.json())
                .then(data => { this.tickets = data; });
            },

            createTicket() {
                if(!this.newTicketSubject.trim() || !this.newTicketMessage.trim()) return;
                let fd = new FormData();
                fd.append('subject', this.newTicketSubject);
                fd.append('message', this.newTicketMessage);
                fetch('api.php?action=create_ticket', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.newTicketSubject = '';
                        this.newTicketMessage = '';
                        this.fetchTickets();
                        alert('Votre ticket de support technique a été enregistré.');
                    }
                });
            },

            replyTicket() {
                if(!this.replyMessage.trim() || !this.activeTicket) return;
                let fd = new FormData();
                fd.append('ticket_id', this.activeTicket.id);
                fd.append('message', this.replyMessage);
                fetch('api.php?action=reply_ticket', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.replyMessage = '';
                        this.fetchTickets();
                        this.activeTicket = null;
                    }
                });
            },

            fetchFeed() {
                fetch('api.php?action=get_feed')
                .then(r => r.json())
                .then(data => { this.feedPosts = data; });
            },

            createPost() {
                if (!this.newPostContent.trim()) return;
                let fd = new FormData();
                fd.append('content', this.newPostContent);
                fetch('api.php?action=create_post', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(() => {
                    this.newPostContent = '';
                    this.fetchFeed();
                });
            },

            fetchChannels() {
                fetch('api.php?action=get_channels')
                .then(r => r.json())
                .then(data => {
                    this.channels = data;
                });
            },

            selectChannel(id, name) {
                this.activeChannelId = id;
                this.activeChannelName = '#' + name;
                this.activeGroupId = null;
                this.activePartnerId = null;
                this.fetchChannelMessages();
            },

            fetchChannelMessages() {
                if (!this.activeChannelId) return;
                fetch('api.php?action=get_channel_messages&channel_id=' + this.activeChannelId)
                .then(r => r.json())
                .then(data => { this.channelMessages = data; });
            },

            sendChannelMessage() {
                if (!this.newChannelMsg.trim()) return;
                let fd = new FormData();
                fd.append('channel_id', this.activeChannelId);
                fd.append('message', this.newChannelMsg);
                fetch('api.php?action=send_channel_message', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(() => {
                    this.newChannelMsg = '';
                    this.fetchChannelMessages();
                });
            },

            fetchGroups() {
                fetch('api.php?action=get_groups')
                .then(r => r.json())
                .then(data => {
                    this.groups = data;
                });
            },

            selectGroup(id, name) {
                this.activeGroupId = id;
                this.activeGroupName = name;
                this.activeChannelId = null;
                this.activePartnerId = null;
                this.fetchGroupMessages();
            },

            fetchGroupMessages() {
                if (!this.activeGroupId) return;
                fetch('api.php?action=get_group_messages&group_id=' + this.activeGroupId)
                .then(r => r.json())
                .then(data => { this.groupMessages = data; });
            },

            createGroup() {
                if (!this.newGroupName.trim()) return;
                let fd = new FormData();
                fd.append('name', this.newGroupName);
                fd.append('description', this.newGroupDesc);
                fetch('api.php?action=create_group', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.newGroupName = '';
                        this.newGroupDesc = '';
                        this.fetchGroups();
                    } else {
                        alert(data.message);
                    }
                });
            },

            sendGroupMessage() {
                if (!this.newGroupMsg.trim()) return;
                let fd = new FormData();
                fd.append('group_id', this.activeGroupId);
                fd.append('message', this.newGroupMsg);
                fetch('api.php?action=send_group_message', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(() => {
                    this.newGroupMsg = '';
                    this.fetchGroupMessages();
                });
            },

            inviteMemberToGroup() {
                if (!this.selectedMemberToInvite) return;
                let fd = new FormData();
                fd.append('group_id', this.activeGroupId);
                fd.append('user_id', this.selectedMemberToInvite);
                fetch('api.php?action=add_group_member', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        alert('Membre ajouté au groupe !');
                        this.selectedMemberToInvite = '';
                    } else {
                        alert(data.message);
                    }
                });
            },

            fetchMembers() {
                fetch('api.php?action=get_members')
                .then(r => r.json())
                .then(data => { this.members = data; });
            },

            selectPartner(id, name) {
                this.activePartnerId = id;
                this.activePartnerName = name;
                this.activeChannelId = null;
                this.activeGroupId = null;
                this.discussionsSubTab = 'active_chat';
                this.appTab = 'discussions';
                this.fetchDirectMessages();
            },

            fetchDirectMessages() {
                if (!this.activePartnerId) return;
                fetch('api.php?action=get_direct_messages&partner_id=' + this.activePartnerId)
                .then(r => r.json())
                .then(data => { this.directMessages = data; });
            },

            sendDirectMessage() {
                if (!this.newDirectMsg.trim()) return;
                let fd = new FormData();
                fd.append('receiver_id', this.activePartnerId);
                fd.append('message', this.newDirectMsg);
                fetch('api.php?action=send_direct_message', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(() => {
                    this.newDirectMsg = '';
                    this.fetchDirectMessages();
                });
            },

            triggerCall(type) {
                this.callType = type;
                this.showCallModal = true;
                this.callingState = 'Mise en relation...';
                setTimeout(() => {
                    this.callingState = 'Sonnerie...';
                }, 1500);
            },

            startVoiceRecording() {
                this.isRecordingVoice = true;
                this.voiceNoteDuration = 0;
                this.voiceNoteTimer = setInterval(() => {
                    this.voiceNoteDuration++;
                }, 1000);
            },

            stopAndSendVoiceRecording() {
                clearInterval(this.voiceNoteTimer);
                this.isRecordingVoice = false;
                let durationLabel = Math.floor(this.voiceNoteDuration / 60) + ':' + (this.voiceNoteDuration % 60).toString().padStart(2, '0');
                let voiceMsg = '🎤 Note vocale (' + durationLabel + ')';
                
                if (this.activeChannelId) {
                    this.newChannelMsg = voiceMsg;
                    this.sendChannelMessage();
                } else if (this.activeGroupId) {
                    this.newGroupMsg = voiceMsg;
                    this.sendGroupMessage();
                } else if (this.activePartnerId) {
                    this.newDirectMsg = voiceMsg;
                    this.sendDirectMessage();
                }
            },

            cancelVoiceRecording() {
                clearInterval(this.voiceNoteTimer);
                this.isRecordingVoice = false;
                this.voiceNoteDuration = 0;
            },

            fetchMeetings() {
                fetch('api.php?action=get_meetings')
                .then(r => r.json())
                .then(data => { this.meetings = data; });
            },

            fetchEvents() {
                fetch('api.php?action=get_events')
                .then(r => r.json())
                .then(data => { this.events = data; });
            },

            fetchAnnouncements() {
                fetch('api.php?action=get_announcements')
                .then(r => r.json())
                .then(data => { this.announcements = data; });
            },

            fetchDocuments() {
                fetch('api.php?action=get_documents')
                .then(r => r.json())
                .then(data => { this.documents = data; });
            },

            filteredCountries() {
                if (!this.myProfile.continent_id) return [];
                return this.geoCountries.filter(c => c.continent_id == this.myProfile.continent_id);
            },
            
            filteredCities() {
                return this.geoCities;
            },
            
            filteredBranches() {
                if (!this.myProfile.city_id) return [];
                return this.geoBranches.filter(b => b.city_id == this.myProfile.city_id);
            },
            
            getProfileCompleteness() {
                let fields = ['first_name', 'last_name', 'phone', 'profession', 'company', 'linkedin_url', 'country_id', 'city_id'];
                let filled = fields.filter(f => this.myProfile[f]).length;
                return Math.round((filled / fields.length) * 100);
            },

            openStory(story) {
                this.showStoryViewer = story;
                story.viewed = true;
                this.storyProgress = 0;
                if(this.storyTimer) clearInterval(this.storyTimer);
                this.storyTimer = setInterval(() => {
                    if(this.storyProgress < 100) {
                        this.storyProgress += 2;
                    } else {
                        this.closeStory();
                    }
                }, 100);
            },

            closeStory() {
                clearInterval(this.storyTimer);
                this.showStoryViewer = null;
                this.storyProgress = 0;
            },

            searchedMembers() {
                if(!this.searchMemberQuery.trim()) return this.members;
                return this.members.filter(m => m.fullname.toLowerCase().includes(this.searchMemberQuery.toLowerCase()));
            },

            getInitials(name) {
                return String(name || "?").trim().split(/\s+/).slice(0,2).map(part => part[0]).join("").toUpperCase();
            },

            goToRegister() {
                this.authMode = 'register';
                this.step = 'register';
            },
            goToLogin() {
                this.authMode = 'login';
                this.step = 'login';
            },
            submitRegisterForm(el) {
                let fd = new FormData(el);
                fetch('api.php?action=register', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.otpSent = true;
                        this.step = 'verification'; 
                    } else {
                        alert(data.message);
                    }
                });
            },
            submitVerificationForm() {
                if (this.otpCode === '1234' || this.otpCode.length === 4) { 
                    this.checkMembershipStatus();
                } else {
                    alert("Code OTP incorrect (essayez 1234 pour tester).");
                }
            },
            submitLoginForm(el) {
                let fd = new FormData(el);
                fetch('api.php?action=login', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.checkMembershipStatus();
                    } else {
                        alert(data.message);
                    }
                });
            },
            submitLocalisationForm() {
                let fd = new FormData();
                fd.append('continent_id', this.myProfile.continent_id);
                fd.append('country_id', this.myProfile.country_id);
                fd.append('city_id', this.myProfile.city_id);
                fd.append('branch_id', this.myProfile.branch_id);
                fetch('api.php?action=update_profile', { 
                    method: 'POST', 
                    body: fd,
                    headers: this.getPostHeaders()
                })
                .then(r => r.json())
                .then(data => {
                    if(data.success) {
                        this.step = 'payment'; 
                    } else {
                        alert("Erreur d'enregistrement géographique.");
                    }
                });
            }
        };
    }
  </script>
</head>
<body x-data="mainApp()">
  <div id="app">

    <!-- ==========================================
       PAGES PRÉ-INSCRIPTION & INTÉGRATION AUTH (M01-M12)
       ========================================== -->

    <!-- M01 : Splash / Chargement d'initialisation -->
    <template x-if="step === 'welcome' && !geoContinents.length">
      <main class="auth-wrap">
        <section class="auth-card" style="text-align: center;">
          <div class="brand-mark" style="margin: 0 auto 15px;">G10</div>
          <div class="loading">Initialisation de la console sécurisée...</div>
        </section>
      </main>
    </template>

    <!-- M02 : Onboarding linguistique / Preferences -->
    <template x-if="step === 'welcome' && geoContinents.length && onboardingLang === ''">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Choisir la langue</h1>
            <p>Veuillez sélectionner votre langue de préférence pour continuer.</p>
          </div>
          <div style="display: grid; gap: 8px;">
            <button class="btn primary full" @click="onboardingLang = 'fr'">Français</button>
            <button class="btn ghost full" @click="onboardingLang = 'en'">English</button>
          </div>
        </section>
      </main>
    </template>

    <!-- M03 : Bienvenue / Welcome Screen -->
    <template x-if="step === 'welcome' && geoContinents.length && onboardingLang !== ''">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1><?= $welcomeTitle ?></h1>
            <p><?= $welcomeDesc ?></p>
          </div>
          <button class="btn primary full" style="margin-bottom: 10px;" @click="goToRegister()">Créer mon compte d’adhésion</button>
          <button class="btn ghost full" @click="goToLogin()">Se connecter à l’espace membre</button>
        </section>
      </main>
    </template>

    <!-- M04 : Inscription d'adhésion -->
    <template x-if="step === 'register'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Créer votre compte</h1>
            <p>Rejoignez le réseau professionnel mondial G10.</p>
          </div>
          <form @submit.prevent="submitRegisterForm($el)">
            <div class="field">
              <label>Nom complet</label>
              <input name="fullname" required autocomplete="name" placeholder="Prénom Nom">
            </div>
            <div class="field">
              <label>Adresse email</label>
              <input name="email" type="email" required autocomplete="email" placeholder="nom@exemple.com">
            </div>
            <div class="field">
              <label>Mot de passe</label>
              <input name="password" type="password" required autocomplete="new-password" placeholder="Saisir un mot de passe sécurisé">
            </div>
            <button class="btn primary full" type="submit">Valider et recevoir mon OTP</button>
          </form>
          <button class="btn ghost full" style="margin-top:12px" @click="step = 'welcome'">Retour</button>
        </section>
      </main>
    </template>

    <!-- M05 : Vérification de sécurité OTP -->
    <template x-if="step === 'verification'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Validation d'identité</h1>
            <p>Saisissez le code de vérification à 4 chiffres envoyé à votre adresse.</p>
          </div>
          <form @submit.prevent="submitVerificationForm()">
            <div class="field">
              <label>Code OTP de validation</label>
              <input type="text" x-model="otpCode" required maxlength="4" style="text-align: center; font-size: 24px; letter-spacing: 10px;" placeholder="0000">
            </div>
            <button class="btn primary full" type="submit">Vérifier mon identité</button>
          </form>
          <button class="btn ghost full" style="margin-top:12px" @click="step = 'register'">Retour</button>
        </section>
      </main>
    </template>

    <!-- M06 : Connexion au hub d'accès -->
    <template x-if="step === 'login'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Connexion membre</h1>
            <p>Accédez à votre espace international de coopération.</p>
          </div>
          <form @submit.prevent="submitLoginForm($el)">
            <div class="field">
              <label>Adresse email</label>
              <input name="email" type="email" required autocomplete="email" placeholder="nom@exemple.com">
            </div>
            <div class="field">
              <label>Mot de passe</label>
              <input name="password" type="password" required autocomplete="current-password" placeholder="Mot de passe">
            </div>
            <button class="btn primary full" type="submit">Se connecter</button>
          </form>
          <button class="btn ghost full" style="margin-top:12px" @click="step = 'forgot_password'">Mot de passe oublié ?</button>
          <button class="btn ghost full" style="margin-top:8px" @click="step = 'welcome'">Retour</button>
        </section>
      </main>
    </template>

    <!-- M07 : Mot de passe perdu -->
    <template x-if="step === 'forgot_password'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Récupération d'accès</h1>
            <p>Saisissez votre email pro pour générer un code de réinitialisation.</p>
          </div>
          <form @submit.prevent="alert('Un code de restauration a été envoyé à votre adresse.'); step = 'login';">
            <div class="field">
              <label>Adresse email enregistrée</label>
              <input type="email" x-model="resetEmail" required placeholder="nom@exemple.com">
            </div>
            <button class="btn primary full" type="submit">Générer le lien d'accès</button>
          </form>
          <button class="btn ghost full" style="margin-top:12px" @click="step = 'login'">Annuler</button>
        </section>
      </main>
    </template>

    <!-- M08 : Localisation antenne d'adhésion -->
    <template x-if="step === 'localisation'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Rattachement géographique</h1>
            <p>Veuillez déclarer votre antenne locale de rattachement.</p>
          </div>
          <form @submit.prevent="submitLocalisationForm()">
            <div class="field">
              <label>Continent de résidence</label>
              <select x-model="myProfile.continent_id" required>
                <option value="">Sélectionner</option>
                <template x-for="cont in geoContinents" :key="cont.id">
                  <option :value="cont.id" x-text="cont.name"></option>
                </template>
              </select>
            </div>
            <div class="field" x-show="myProfile.continent_id">
              <label>Pays de résidence</label>
              <select x-model="myProfile.country_id" required>
                <option value="">Sélectionner</option>
                <template x-for="c in filteredCountries()" :key="c.id">
                  <option :value="c.id" x-text="c.name"></option>
                </template>
              </select>
            </div>
            <div class="field" x-show="myProfile.country_id">
              <label>Ville de résidence</label>
              <select x-model="myProfile.city_id" required>
                <option value="">Sélectionner</option>
                <template x-for="v in filteredCities()" :key="v.id">
                  <option :value="v.id" x-text="v.name"></option>
                </template>
              </select>
            </div>
            <div class="field" x-show="myProfile.city_id">
              <label>Antenne locale</label>
              <select x-model="myProfile.branch_id" required>
                <option value="">Sélectionner</option>
                <template x-for="b in filteredBranches()" :key="b.id">
                  <option :value="b.id" x-text="b.name"></option>
                </template>
              </select>
            </div>
            <button class="btn primary full" type="submit">Valider et continuer</button>
          </form>
          <button class="btn ghost full" style="margin-top:12px" @click="logout()">Annuler</button>
        </section>
      </main>
    </template>

    <!-- M09, M10, M11 : Choix d'adhésion, Paiements & Envoi justificatif d'origine -->
    <template x-if="step === 'payment'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Choix de la formule</h1>
            <p>Choisissez votre formule puis envoyez le justificatif de transfert.</p>
          </div>
          <form @submit.prevent="
              let fd = new FormData($el);
              fetch('api.php?action=submit_payment', { 
                  method: 'POST', 
                  body: fd,
                  headers: getPostHeaders()
              })
              .then(r => r.json())
              .then(data => {
                  if(data.success) {
                      removePreview();
                      checkMembershipStatus();
                  } else {
                      alert(data.message);
                  }
              })
          " enctype="multipart/form-data">
            
            <div class="field">
              <label>Formules d'adhésions</label>
              <?php foreach ($allPlans as $p): ?>
                <label class="plan" :class="selectedPlanId == '<?= $p['id'] ?>' ? 'selected' : ''" @click="selectedPlanId = '<?= $p['id'] ?>'">
                  <span>
                    <input type="radio" name="plan_id" value="<?= $p['id'] ?>" :checked="selectedPlanId == '<?= $p['id'] ?>'" style="margin-right:8px;">
                    <strong><?= htmlspecialchars($p['name']) ?></strong>
                    <small><?= htmlspecialchars($p['description']) ?></small>
                  </span>
                  <span class="plan-price"><?= htmlspecialchars($p['price']) ?> <?= htmlspecialchars($p['currency_symbol']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>

            <div class="field">
              <label>Mode de transfert</label>
              <select name="method_id" required @change="updateInstructions($event); selectedMethodId = $event.target.value">
                <option value="">Sélectionner un moyen de transfert</option>
                <?php foreach ($transferMethods as $method): ?>
                  <option value="<?= $method['id'] ?>" 
                          data-instructions="<?= htmlspecialchars($method['instructions']) ?>"
                          data-code="<?= htmlspecialchars($method['country_code'] ?? '') ?>"
                          data-phone="<?= htmlspecialchars($method['phone_number'] ?? '') ?>">
                      <?= htmlspecialchars($method['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="notice" x-show="selectedMethodInstructions">
              <strong>Instructions</strong>
              <p x-text="selectedMethodInstructions"></p>
              <p x-show="selectedMethodPhone" x-text="selectedMethodPhone"></p>
            </div>

            <div class="field">
              <label>Référence de transaction</label>
              <input name="transaction_reference" placeholder="Référence fournie par votre opérateur">
            </div>

            <div class="field">
              <label>Justificatif de paiement (M11)</label>
              <div class="empty" x-show="!imagePreview" style="cursor: pointer; position: relative;">
                <span style="display: block; margin-bottom: 5px;">📷 Cliquer pour téléverser le reçu</span>
                <input type="file" name="proof" required @change="previewImage($event)" style="opacity: 0; position: absolute; inset: 0; cursor: pointer;">
              </div>
              <div class="card panel" x-show="imagePreview" style="text-align: center; background: var(--surface-2);">
                <img :src="imagePreview" style="max-height: 180px; max-width: 100%; border-radius: 8px;">
                <div style="margin-top: 10px;">
                  <button type="button" class="btn danger" @click="removePreview()">Supprimer</button>
                </div>
              </div>
            </div>

            <button class="btn primary full" type="submit">Envoyer le justificatif</button>
          </form>
          <button class="btn ghost full" style="margin-top: 10px;" @click="logout()">Annuler</button>
        </section>
      </main>
    </template>

    <!-- M12 : Adhésion en attente (Synchronisé en tâche de fond) -->
    <template x-if="step === 'pending_verification'">
      <main class="auth-wrap">
        <section class="auth-card">
          <div class="auth-brand">
            <span class="brand-mark">G10</span>
            <h1>Adhésion en attente</h1>
            <p>Votre paiement est en cours de vérification par le service financier.</p>
            <div class="loading" style="margin-top:15px; font-style:italic;">Recherche automatique de validation active...</div>
          </div>
          <button class="btn primary full" style="margin-bottom: 10px;" @click="checkMembershipStatus()">Actualiser le statut</button>
          <button class="btn ghost full" @click="logout()">Changer de compte</button>
        </section>
      </main>
    </template>

    <!-- ==========================================
       STEP 5 : HUB COMMUNAUTAIRE COMPLET (APPROVED)
       ========================================== -->
    <template x-if="step === 'hub'">
      <div class="app">
        <div class="shell">
          
          <!-- SIDEBAR GAUCHE AVEC MENU COMPLET À 27 ENTRÉES -->
          <aside class="sidebar">
            <a class="brand" href="#" @click.prevent="appTab = 'feed'; fetchFeed();">
              <span class="brand-mark">G10</span>
              <div>
                <strong>G10 HUB</strong>
                <small>international</small>
              </div>
            </a>
            
            <div class="nav-title">Menu application</div>
            <nav class="nav">
              <button :class="appTab === 'feed' ? 'active' : ''" @click="appTab = 'feed'; fetchFeed();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                <span>Accueil</span>
              </button>
              <button :class="appTab === 'profile' ? 'active' : ''" @click="appTab = 'profile'; loadMyProfile();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>Mon profil</span>
              </button>
              <button :class="appTab === 'membership_card' ? 'active' : ''" @click="appTab = 'membership_card';">
                <svg class="svg-icon" viewBox="0 0 24 24"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                <span>Carte membre</span>
              </button>
              <button :class="appTab === 'my_membership' ? 'active' : ''" @click="appTab = 'my_membership';">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Mon adhésion</span>
              </button>
              <button :class="appTab === 'payments' ? 'active' : ''" @click="appTab = 'payments';">
                <svg class="svg-icon" viewBox="0 0 24 24"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                <span>Paiements</span>
              </button>
              <button :class="appTab === 'invoices' ? 'active' : ''" @click="appTab = 'invoices'; fetchInvoices();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                <span>Factures & reçus</span>
              </button>
              <button :class="appTab === 'directory' ? 'active' : ''" @click="appTab = 'directory'; fetchMembers();">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <span>Annuaire</span>
              </button>
              <button :class="appTab === 'social_feed' ? 'active' : ''" @click="appTab = 'social_feed';">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                <span>Fil communautaire</span>
              </button>
              <button :class="appTab === 'groups' ? 'active' : ''" @click="appTab = 'groups'; fetchGroups();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Groupes</span>
              </button>
              <button :class="appTab === 'discussions' ? 'active' : ''" @click="appTab = 'discussions'; fetchChannels();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Salons & chats</span>
              </button>
              <button :class="appTab === 'private_conv' ? 'active' : ''" @click="appTab = 'private_conv';">
                <svg class="svg-icon" viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                <span>Messages direct</span>
              </button>
              <button :class="appTab === 'events' ? 'active' : ''" @click="appTab = 'events'; fetchEvents();">
                <svg class="svg-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                <span>Événements</span>
              </button>
              <button :class="appTab === 'meetings' ? 'active' : ''" @click="appTab = 'meetings'; fetchMeetings();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M23 7a2 2 0 0 0-2-2h-4.2a2 2 0 0 0-1.6.8L12 9l-3.2-3.2A2 2 0 0 0 7.2 5H3a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h4.2a2 2 0 0 0 1.6-.8L12 15l3.2 3.2a2 2 0 0 0 1.6.8H21a2 2 0 0 0 2-2V7z"/></svg>
                <span>Réunions</span>
              </button>
              <button :class="appTab === 'polls' ? 'active' : ''" @click="appTab = 'polls'; fetchPolls();">
                <svg class="svg-icon" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                <span>Votes & sondages</span>
              </button>
              <button :class="appTab === 'documents' ? 'active' : ''" @click="appTab = 'documents'; fetchDocuments();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                <span>Documents</span>
              </button>
              <button :class="appTab === 'academy' ? 'active' : ''" @click="appTab = 'academy'; fetchCourses();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 2 2 3 6 3s6-1 6-3v-5"/></svg>
                <span>Académie</span>
              </button>
              <button :class="appTab === 'certificates' ? 'active' : ''" @click="appTab = 'certificates'; fetchCertificates();">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Certificats</span>
              </button>
              <button :class="appTab === 'notifications' ? 'active' : ''" @click="appTab = 'notifications';">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span>Notifications</span>
              </button>
              <button :class="appTab === 'support' ? 'active' : ''" @click="appTab = 'support'; fetchTickets();">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span>Support</span>
              </button>
              <button :class="appTab === 'faq' ? 'active' : ''" @click="appTab = 'faq';">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"/></svg>
                <span>FAQ / Aide</span>
              </button>
              <button :class="appTab === 'settings_tab' ? 'active' : ''" @click="appTab = 'settings_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                <span>Paramètres</span>
              </button>
              <button :class="appTab === 'security_tab' ? 'active' : ''" @click="appTab = 'security_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>Sécurité</span>
              </button>
              <button :class="appTab === 'privacy_tab' ? 'active' : ''" @click="appTab = 'privacy_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>Confidentialité</span>
              </button>
              <button :class="appTab === 'lang_tab' ? 'active' : ''" @click="appTab = 'lang_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                <span>Langue</span>
              </button>
              <button :class="appTab === 'appearance_tab' ? 'active' : ''" @click="appTab = 'appearance_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                <span>Apparence</span>
              </button>
              <button :class="appTab === 'about_tab' ? 'active' : ''" @click="appTab = 'about_tab';">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                <span>À propos</span>
              </button>
              <button @click="logout()">
                <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span>Déconnexion</span>
              </button>
            </nav>

            <div class="sidebar-spacer"></div>
            <div class="verified">
              <strong>Espace membre connecté</strong>
              <p>Branches et antennes rattachées au réseau international.</p>
            </div>

            <!-- Mini profil utilisateur -->
            <div class="user-mini">
              <span class="avatar">
                <template x-if="myProfile.avatar_url">
                  <img :src="myProfile.avatar_url" alt="">
                </template>
                <template x-if="!myProfile.avatar_url">
                  <span x-text="getInitials(myProfile.display_name || username)"></span>
                </template>
              </span>
              <div>
                <strong x-text="myProfile.display_name || username || 'Membre G10'"></strong>
                <span x-text="myProfile.profession || 'Membre G10'"></span>
              </div>
            </div>
          </aside>

          <!-- MAIN PORTION -->
          <section class="main">
            
            <!-- TOPBAR -->
            <header class="topbar">
              <label class="search">
                <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input id="global-search" x-model="searchMemberQuery" placeholder="Rechercher un membre dans le hub…">
                <kbd>⌘ K</kbd>
              </label>
              <div class="top-actions">
                <button class="icon-btn" @click="appTab = 'notifications'" title="Notifications">
                  <svg class="svg-icon" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                  <span class="notification-dot" x-show="announcements.length > 0"></span>
                </button>
                <button class="icon-btn" @click="logout()" title="Déconnexion">
                  <svg class="svg-icon" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                </button>
              </div>
            </header>

            <!-- CONTENT LAYER -->
            <main class="content">

              <!-- M13 : Accueil / Dashboard principal -->
              <div x-show="appTab === 'feed'">
                <div class="welcome">
                  <div>
                    <div class="eyebrow">Dashboard Principal</div>
                    <h1 x-text="'Bonjour, ' + (myProfile.display_name || username)"></h1>
                    <p>Résumé d'activité, événements programmés et alertes.</p>
                  </div>
                </div>

                <!-- Annonces Épinglées (Synchronisées avec l'admin) -->
                <template x-if="announcements.length > 0">
                  <section class="notice">
                    <strong>Annonces de la gouvernance</strong>
                    <template x-for="ann in announcements" :key="ann.id">
                      <div class="notice-item">
                        <p><b x-text="ann.title"></b></p>
                        <p x-text="ann.content"></p>
                      </div>
                    </template>
                  </section>
                </template>

                <!-- Métriques clés -->
                <div class="metrics grid">
                  <section class="metric primary card">
                    <span class="metric-icon">
                      <svg class="svg-icon" viewBox="0 0 24 24" style="width: 22px; height: 22px;"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
                    </span>
                    <strong x-text="members.length || '—'"></strong>
                    <span>Membres actifs</span>
                    <small>Branches raccordées</small>
                  </section>
                  <section class="metric card">
                    <span class="metric-icon">
                      <svg class="svg-icon" viewBox="0 0 24 24" style="width: 22px; height: 22px;"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    </span>
                    <strong x-text="feedPosts.length"></strong>
                    <span>Publications</span>
                    <small>Échanges d'activité</small>
                  </section>
                  <section class="metric card">
                    <span class="metric-icon">
                      <svg class="svg-icon" viewBox="0 0 24 24" style="width: 22px; height: 22px;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </span>
                    <strong x-text="events.length + meetings.length"></strong>
                    <span>Événements</span>
                    <small>Rendez-vous planifiés</small>
                  </section>
                  <section class="metric card">
                    <span class="metric-icon">
                      <svg class="svg-icon" viewBox="0 0 24 24" style="width: 22px; height: 22px;"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    </span>
                    <strong x-text="documents.length"></strong>
                    <span>Ressources</span>
                    <small>Documents partagés</small>
                  </section>
                </div>

                <div class="columns">
                  <div>
                    <section class="card panel composer">
                      <div class="section-head">
                        <h2>Résumé de l'Antenne</h2>
                      </div>
                      <div class="list">
                        <div class="list-item">
                          <div>
                            <strong>Rattachement principal</strong>
                            <span x-text="myProfile.branch_id ? 'Rattaché à l\'antenne locale G10' : 'Aucune antenne géographique définie.'"></span>
                          </div>
                        </div>
                      </div>
                    </section>
                  </div>
                  <aside>
                    <section class="card panel">
                      <div class="section-head">
                        <h2>Derniers Documents</h2>
                      </div>
                      <div class="list">
                        <template x-for="doc in documents.slice(0, 3)" :key="doc.id">
                          <div class="list-item">
                            <div>
                              <strong x-text="doc.title"></strong>
                              <span x-text="'Auteur : ' + doc.author"></span>
                            </div>
                          </div>
                        </template>
                      </div>
                    </section>
                  </aside>
                </div>
              </div>

              <!-- M14, M15 : Mon profil & modifier profil complet -->
              <div x-show="appTab === 'profile'">
                <section class="columns">
                  <div>
                    <section class="profile-card">
                      <div style="display:flex;align-items:center;gap:13px">
                        <span class="avatar large">
                          <template x-if="myProfile.avatar_url">
                            <img :src="myProfile.avatar_url" alt="">
                          </template>
                          <template x-if="!myProfile.avatar_url">
                            <span x-text="getInitials(myProfile.display_name || username)"></span>
                          </template>
                        </span>
                        <div>
                          <div class="eyebrow" style="color:#d7e1ff">Identité Professionnelle</div>
                          <h2 x-text="myProfile.display_name || username || 'Adhérent G10'"></h2>
                          <p x-text="myProfile.profession || 'Membre G10'"></p>
                        </div>
                      </div>
                      <span class="profile-mark">G10</span>
                    </section>

                    <section class="card panel" style="margin-top:17px">
                      <div class="section-head">
                        <strong>Complétude de votre profil (<span x-text="getProfileCompleteness() + '%'"></span>)</strong>
                        <button class="btn ghost" @click="exportUserData()">Exporter les données JSON (M22)</button>
                      </div>
                      <div class="progress">
                        <i :style="'width:' + getProfileCompleteness() + '%'"></i>
                      </div>
                    </section>
                  </div>

                  <section class="card panel">
                    <div class="section-head">
                      <h2>Formulaire d'identité (M15)</h2>
                    </div>
                    <form id="profile-form" @submit.prevent="saveProfile()">
                      <div class="field">
                        <label>Téléverser un avatar</label>
                        <input type="file" @change="uploadAvatar($event)" accept="image/*">
                      </div>
                      <div class="grid" style="grid-template-columns:1fr 1fr">
                        <div class="field">
                          <label>Prénom</label>
                          <input x-model="myProfile.first_name">
                        </div>
                        <div class="field">
                          <label>Nom</label>
                          <input x-model="myProfile.last_name">
                        </div>
                      </div>
                      <div class="field">
                        <label>Nom d'affichage public</label>
                        <input x-model="myProfile.display_name">
                      </div>
                      <div class="grid" style="grid-template-columns:1fr 1fr">
                        <div class="field">
                          <label>Téléphone pro</label>
                          <input x-model="myProfile.phone">
                        </div>
                        <div class="field">
                          <label>WhatsApp</label>
                          <input x-model="myProfile.whatsapp">
                        </div>
                      </div>
                      <div class="field">
                        <label>Profession</label>
                        <input x-model="myProfile.profession">
                      </div>
                      <div class="field">
                        <label>Entreprise</label>
                        <input x-model="myProfile.company">
                      </div>
                      <div class="field">
                        <label>Biographie</label>
                        <textarea x-model="myProfile.biography"></textarea>
                      </div>
                      <div class="btn-row">
                        <button class="btn primary" type="submit">Sauvegarder</button>
                      </div>
                    </form>
                  </section>
                </section>
              </div>

              <!-- M17 : Carte membre virtuelle G10 -->
              <div x-show="appTab === 'membership_card'">
                <section class="card panel" style="max-width: 480px; margin: 0 auto; text-align: center;">
                  <div class="section-head" style="justify-content: center;">
                    <h2>Carte de membre certifiée</h2>
                  </div>
                  <div style="background: linear-gradient(135deg, var(--primary-2), var(--primary)); color: #fff; padding: 25px; border-radius: 20px; box-shadow: var(--shadow);">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 20px;">
                      <span style="font-family:'Courier New'; font-weight:900; font-size: 20px; letter-spacing: -1px;">G10 INTERNATIONAL</span>
                      <span style="background: rgba(255,255,255,0.2); padding: 4px 8px; border-radius: 8px; font-size: 10px;">ID ACTIF</span>
                    </div>
                    <div style="margin-bottom: 20px;">
                      <h3 style="margin: 0; font-size: 20px;" x-text="myProfile.display_name || username"></h3>
                      <p style="margin: 4px 0 0; font-size: 11px; opacity: 0.9;" x-text="myProfile.profession || 'Membre réseau G10'"></p>
                    </div>
                    <!-- QR Code simulé -->
                    <div style="background: #fff; padding: 10px; display: inline-block; border-radius: 12px; margin-bottom: 15px;">
                      <div style="width: 100px; height: 100px; background: repeating-linear-gradient(45deg, #000, #000 10px, #fff 10px, #fff 20px);"></div>
                    </div>
                    <div style="font-family: 'Courier New'; font-size: 12px; opacity: 0.8;">
                      Code : G10-MEM-<?= str_pad($_SESSION['user_id'] ?? '0', 5, '0', STR_PAD_LEFT) ?>
                    </div>
                  </div>
                </section>
              </div>

              <!-- M18, M19 : Mon adhésion & renouvellement -->
              <div x-show="appTab === 'my_membership'">
                <section class="columns">
                  <div class="card panel">
                    <div class="section-head">
                      <h2>État de l'adhésion</h2>
                    </div>
                    <div class="list-item">
                      <div>
                        <strong>Statut de validation d'accès</strong>
                        <span x-text="'Statut : ' + status"></span>
                        <span x-text="'Niveau de vérification : ' + verificationLevel"></span>
                      </div>
                    </div>
                  </div>
                  <div class="card panel">
                    <div class="section-head">
                      <h2>Renouvellement de l'adhésion</h2>
                    </div>
                    <p style="font-size: 12px;" class="muted">Prolongez votre souscription annuelle ou basculez vers une offre supérieure.</p>
                    <button class="btn primary" @click="step = 'payment'">Initier un renouvellement d'adhésion</button>
                  </div>
                </section>
              </div>

              <!-- M05, M10 : Paiements -->
              <div x-show="appTab === 'payments'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Traitement de paiements d'adhésions</h2>
                  </div>
                  <p style="font-size: 12px;" class="muted">Soumettez une nouvelle preuve d'adhésion pour étendre vos accès au hub.</p>
                  <button class="btn primary" @click="step = 'payment'">Effectuer un dépôt</button>
                </section>
              </div>

              <!-- M20 : Factures & Reçus -->
              <div x-show="appTab === 'invoices'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Factures & Reçus fiscaux d'adhésion</h2>
                  </div>
                  <div class="list">
                    <template x-for="inv in invoices" :key="inv.id">
                      <div class="list-item" style="justify-content: space-between;">
                        <div>
                          <strong x-text="inv.invoice_number"></strong>
                          <span x-text="'Montant : ' + inv.amount + ' CFA'"></span>
                        </div>
                        <button class="btn ghost" @click="alert('Impression du PDF de la facture : ' + inv.invoice_number)">Télécharger PDF (M20)</button>
                      </div>
                    </template>
                    <template x-if="!invoices.length">
                      <div class="empty">Aucune facture enregistrée pour le moment.</div>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M21, M22 : Annuaire & Profil d'un membre -->
              <div x-show="appTab === 'directory'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Membres enregistrés sur l'annuaire</h2>
                  </div>
                  <div class="field" style="margin-bottom: 15px;">
                    <input x-model="searchMemberQuery" placeholder="Rechercher un membre par nom, ville ou antenne...">
                  </div>
                  <div class="list">
                    <template x-for="mem in searchedMembers()" :key="mem.id">
                      <div class="list-item" style="justify-content: space-between; align-items: center;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                          <span class="avatar">
                            <span x-text="getInitials(mem.fullname)"></span>
                          </span>
                          <div>
                            <strong x-text="mem.fullname"></strong>
                            <span x-text="mem.profession || 'Membre G10'"></span>
                          </div>
                        </div>
                        <button class="btn ghost" @click="selectPartner(mem.id, mem.fullname)">Discuter</button>
                      </div>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M23, M24, M25 : Fil communautaire, publication & détails -->
              <div x-show="appTab === 'social_feed'">
                <div class="columns">
                  <div>
                    <section class="card panel composer">
                      <div class="section-head">
                        <h2>Créer une publication</h2>
                      </div>
                      <form id="feed-post-form" @submit.prevent="createPost()">
                        <textarea x-model="newPostContent" required placeholder="Quoi de neuf aujourd'hui dans votre antenne ?"></textarea>
                        <div class="btn-row">
                          <button class="btn primary" type="submit">Publier sur le fil</button>
                        </div>
                      </form>
                    </section>

                    <div class="list">
                      <template x-for="post in feedPosts" :key="post.id">
                        <article class="post card">
                          <div class="post-head">
                            <span class="avatar">
                              <span x-text="getInitials(post.author_name)"></span>
                            </span>
                            <div>
                              <strong x-text="post.author_name"></strong>
                              <span x-text="new Date(post.created_at).toLocaleDateString()"></span>
                            </div>
                          </div>
                          <div class="post-body" x-text="post.content"></div>
                          <div class="post-foot">
                            <button class="post-action" @click="alert('Vous aimez ce post communautaire.')">♡ J'aime</button>
                            <button class="post-action" @click="alert('Ouverture des commentaires M25.')">Commentaires</button>
                          </div>
                        </article>
                      </template>
                    </div>
                  </div>
                  <aside>
                    <div class="card panel">
                      <h3>Réseau G10</h3>
                      <p style="font-size: 11px;" class="muted">Interagissez avec les adhérents rattachés à vos branches.</p>
                    </div>
                  </aside>
                </div>
              </div>

              <!-- M26, M27, M28 : Groupes, détails et création de groupes -->
              <div x-show="appTab === 'groups'">
                <section class="columns">
                  <div class="card panel">
                    <div class="section-head">
                      <h2>Mes Groupes </h2>
                    </div>
                    <div class="list">
                      <template x-for="g in groups" :key="g.id">
                        <div class="list-item" style="justify-content: space-between;">
                          <div>
                            <strong x-text="g.name"></strong>
                            <span x-text="g.description || 'Groupe privé'"></span>
                          </div>
                          <button class="btn primary" @click="selectGroup(g.id, g.name)">Ouvrir le groupe</button>
                        </div>
                      </template>
                    </div>
                  </div>

                  <div class="card panel">
                    <div class="section-head">
                      <h2>Créer un groupe de discussion</h2>
                    </div>
                    <form @submit.prevent="createGroup()">
                      <div class="field">
                        <label>Nom du groupe de travail</label>
                        <input x-model="newGroupName" required placeholder="Ex: Groupe Finances">
                      </div>
                      <div class="field">
                        <label>Description thématique</label>
                        <textarea x-model="newGroupDesc" placeholder="Objectifs et thèmes abordés..."></textarea>
                      </div>
                      <button class="btn primary full" type="submit">Créer le groupe</button>
                    </form>
                  </div>
                </section>
              </div>

              <!-- M29, M30, M31, M32 : Discussions, Salons publics et messagerie privée -->
              <div x-show="appTab === 'discussions'">
                <section class="card chat-shell">
                  <div class="chat-head">
                    <h2 x-text="activeChannelId ? activeChannelName : (activeGroupId ? activeGroupName : (activePartnerId ? activePartnerName : 'Espace de discussion principal'))"></h2>
                    <div class="btn-row">
                      <template x-if="activePartnerId">
                        <button class="btn ghost" style="padding:6px 12px;" @click="triggerCall('voice')">☎ Appeler</button>
                      </template>
                      <button class="btn ghost" style="padding:6px 12px;" @click="discussionsSubTab = 'chats'">Retour</button>
                    </div>
                  </div>

                  <div class="tabs" style="padding: 12px 14px 0; margin: 0;">
                    <button :class="discussionsSubTab === 'chats' ? 'active' : ''" @click="discussionsSubTab = 'chats'">Discussions actives</button>
                    <button :class="discussionsSubTab === 'salons' ? 'active' : ''" @click="discussionsSubTab = 'salons'">Salons publics</button>
                  </div>

                  <!-- Salons publics M29 -->
                  <div x-show="discussionsSubTab === 'salons'" class="chat-list">
                    <div class="list">
                      <template x-for="ch in channels" :key="ch.id">
                        <div class="list-item" style="justify-content: space-between;">
                          <div>
                            <strong x-text="' ' + ch.name"></strong>
                            <span x-text="ch.description"></span>
                          </div>
                          <button class="btn primary" @click="selectChannel(ch.id, ch.name); discussionsSubTab = 'active_chat'">Rejoindre le salon</button>
                        </div>
                      </template>
                    </div>
                  </div>

                  <!-- Discussions actives M30 / M31 -->
                  <div x-show="discussionsSubTab === 'chats' && !activeChannelId && !activeGroupId && !activePartnerId" class="chat-list">
                    <div class="list">
                      <template x-for="mem in members" :key="mem.id">
                        <div class="list-item" style="justify-content: space-between;" x-show="mem.id != userId">
                          <div style="display:flex; align-items:center; gap:10px;">
                            <span class="avatar">
                              <span x-text="getInitials(mem.fullname)"></span>
                            </span>
                            <div>
                              <strong x-text="mem.fullname"></strong>
                              <span x-text="mem.profession || 'Membre G10'"></span>
                            </div>
                          </div>
                          <button class="btn ghost" @click="selectPartner(mem.id, mem.fullname); discussionsSubTab = 'active_chat'">Message privé</button>
                        </div>
                      </template>
                    </div>
                  </div>

                  <!-- Fenêtre de chat actif M32 -->
                  <div x-show="discussionsSubTab === 'active_chat'" style="display:contents;">
                    <div class="chat-messages">
                      <template x-if="activeChannelId">
                        <div style="display:contents;">
                          <template x-for="msg in channelMessages" :key="msg.id">
                            <div class="message" :class="msg.sender_name === username ? 'me' : ''">
                              <div class="bubble">
                                <small style="display:block; text-align:left; font-weight:700; color:var(--primary);" x-text="msg.sender_name"></small>
                                <p x-text="msg.message" style="margin:4px 0 0;"></p>
                              </div>
                            </div>
                          </template>
                        </div>
                      </template>
                      <template x-if="activePartnerId">
                        <div style="display:contents;">
                          <template x-for="msg in directMessages" :key="msg.id">
                            <div class="message" :class="msg.sender_name === username ? 'me' : ''">
                              <div class="bubble">
                                <p x-text="msg.message" style="margin:0;"></p>
                              </div>
                            </div>
                          </template>
                        </div>
                      </template>
                    </div>

                    <div class="chat-compose">
                      <button class="icon-btn" @click="showAttachmentMenu = !showAttachmentMenu">+</button>
                      <div x-show="showAttachmentMenu" class="card panel" style="position: absolute; bottom: 65px; left: 15px; z-index: 50; width: 220px; display: grid; gap: 8px;" @click.away="showAttachmentMenu = false">
                        <button class="btn ghost" style="text-align:left;" @click="showMediaModal = true; showAttachmentMenu = false;">📁 Ajouter pièce jointe</button>
                      </div>

                      <template x-if="activeChannelId">
                        <input x-model="newChannelMsg" @keydown.enter="sendChannelMessage()" placeholder="Saisissez un message public...">
                      </template>
                      <template x-if="activePartnerId">
                        <input x-model="newDirectMsg" @keydown.enter="sendDirectMessage()" placeholder="Saisissez un message privé...">
                      </template>
                      
                      <button class="icon-btn" @click="activeChannelId ? sendChannelMessage() : sendDirectMessage()">➤</button>
                    </div>
                  </div>
                </section>
              </div>

              <!-- M11 : Messages directs -->
              <div x-show="appTab === 'private_conv'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Conversations privées directes</h2>
                  </div>
                  <div class="list">
                    <template x-for="mem in members" :key="mem.id">
                      <div class="list-item" style="justify-content: space-between;" x-show="mem.id != userId">
                        <div style="display: flex; align-items: center; gap: 10px;">
                          <span class="avatar">
                            <span x-text="getInitials(mem.fullname)"></span>
                          </span>
                          <div>
                            <strong x-text="mem.fullname"></strong>
                            <span x-text="mem.profession || 'Membre G10'"></span>
                          </div>
                        </div>
                        <button class="btn primary" @click="selectPartner(mem.id, mem.fullname)">Discuter</button>
                      </div>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M34, M35, M36 : Événements, détails & inscriptions -->
              <div x-show="appTab === 'events'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Événements internationaux G10</h2>
                  </div>
                  <div class="list">
                    <template x-for="ev in events" :key="ev.id">
                      <article class="list-item" style="display: block;">
                        <strong x-text="ev.title"></strong>
                        <p style="font-size:12px; margin: 4px 0;" x-text="ev.description"></p>
                        <small style="display:block; margin-bottom: 8px;" class="faint" x-text="'Lieu : ' + ev.location + '  ·  Le : ' + new Date(ev.date_time).toLocaleString()"></small>
                        <button class="btn primary" @click="alert('Inscription enregistrée pour cet événement (M35).')">S'inscrire</button>
                      </article>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M37 : Réunions -->
              <div x-show="appTab === 'meetings'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Réunions de visioconférences programmées</h2>
                  </div>
                  <div class="list">
                    <template x-for="meet in meetings" :key="meet.id">
                      <article class="list-item" style="display:block;">
                        <strong x-text="meet.title"></strong>
                        <p style="font-size:12px; margin:4px 0;" x-text="meet.description"></p>
                        <small style="display:block; margin-bottom:8px;" class="faint" x-text="'Heure de connexion : ' + new Date(meet.date_time).toLocaleString()"></small>
                        <a class="btn cyan" :href="meet.link" target="_blank">Rejoindre la réunion</a>
                      </article>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M38 : Sondages & consultations (Mises à jour automatiques des totaux) -->
              <div x-show="appTab === 'polls'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Sondages & Consultations de gouvernance</h2>
                  </div>
                  <div class="list">
                    <template x-for="poll in polls" :key="poll.id">
                      <article class="list-item" style="display:block;">
                        <strong x-text="poll.question" style="font-size:14px; display:block; margin-bottom:10px;"></strong>
                        <div style="display:grid; gap:6px;">
                          <template x-for="opt in poll.options" :key="opt.id">
                            <button class="btn ghost full" style="justify-content:space-between; text-align:left;" @click="votePoll(poll.id, opt.id)">
                              <span x-text="opt.option_text"></span>
                              <strong x-text="opt.votes_count + ' votes'"></strong>
                            </button>
                          </template>
                        </div>
                      </article>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M39, M40 : Documents details & GED -->
              <div x-show="appTab === 'documents'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Bibliothèque GED Partagée</h2>
                  </div>
                  <div class="list">
                    <template x-for="doc in documents" :key="doc.id">
                      <div class="list-item" style="justify-content:space-between; align-items:center;">
                        <div>
                          <strong x-text="doc.title"></strong>
                          <span x-text="'Catégorie : ' + doc.category + '  ·  Archivé par : ' + doc.author"></span>
                        </div>
                        <a class="btn ghost" :href="doc.file_path" target="_blank">Consulter / Télécharger</a>
                      </div>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M41, M42, M43 : Académie, cours & Quizzes -->
              <div x-show="appTab === 'academy'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Académie de formation</h2>
                  </div>
                  
                  <template x-if="activeCourse">
                    <div class="card panel" style="background:var(--surface-2); margin-top:15px;">
                      <div class="section-head">
                        <h3 x-text="activeCourse.title"></h3>
                        <button class="btn ghost" @click="activeCourse = null">Fermer</button>
                      </div>
                      
                      <!-- Leçons M42 -->
                      <div style="margin-top:15px;">
                        <div class="eyebrow">Supports de cours</div>
                        <template x-for="lesson in courseDetails.lessons" :key="lesson.id">
                          <div style="padding:10px 0; border-top:1px solid var(--line);">
                            <strong x-text="lesson.title" style="font-size:13px; display:block; margin-bottom:4px;"></strong>
                            <p class="muted" style="font-size:12px; margin:0;" x-text="lesson.content"></p>
                          </div>
                        </template>
                      </div>

                      <!-- Quiz M43 -->
                      <div style="margin-top:20px; border-top: 1px solid var(--line); padding-top:15px;" x-show="courseDetails.quizzes.length > 0">
                        <div class="eyebrow">Quiz d'Évaluation</div>
                        <template x-for="quiz in courseDetails.quizzes" :key="quiz.id">
                          <div class="field" style="margin-top:12px;">
                            <label x-text="quiz.question" style="font-weight:700;"></label>
                            <label class="plan">
                              <span>
                                <input type="radio" :name="'quiz-' + quiz.id" value="A" @change="selectedAnswers[quiz.id] = 'A'">
                                <span x-text="'A) ' + quiz.option_a"></span>
                              </span>
                            </label>
                            <label class="plan">
                              <span>
                                <input type="radio" :name="'quiz-' + quiz.id" value="B" @change="selectedAnswers[quiz.id] = 'B'">
                                <span x-text="'B) ' + quiz.option_b"></span>
                              </span>
                            </label>
                            <label class="plan">
                              <span>
                                <input type="radio" :name="'quiz-' + quiz.id" value="C" @change="selectedAnswers[quiz.id] = 'C'">
                                <span x-text="'C) ' + quiz.option_c"></span>
                              </span>
                            </label>
                          </div>
                        </template>
                        <button class="btn primary full" style="margin-top:15px;" @click="submitQuiz()">Valider les réponses & Générer l'attestation</button>
                      </div>
                    </div>
                  </template>

                  <div class="list" x-show="!activeCourse">
                    <template x-for="course in courses" :key="course.id">
                      <button class="list-item" @click="loadCourseDetails(course)">
                        <div>
                          <strong x-text="course.title"></strong>
                          <span x-text="course.description"></span>
                        </div>
                        <small>Étudier →</small>
                      </button>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M44 : Certificats d'études -->
              <div x-show="appTab === 'certificates'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Mes Certificats & Attestations obtenus</h2>
                  </div>
                  <div class="list">
                    <template x-for="cert in certificates" :key="cert.id">
                      <div class="list-item">
                        <div>
                          <strong x-text="cert.course_title"></strong>
                          <span x-text="'Code de validation unique : ' + cert.certificate_code + '  ·  Généré le : ' + new Date(cert.issued_at).toLocaleDateString()"></span>
                        </div>
                      </div>
                    </template>
                    <template x-if="!certificates.length">
                      <div class="empty">Vous n'avez pas encore généré d'attestation d'étude.</div>
                    </template>
                  </div>
                </section>
              </div>

              <!-- M33 : Notifications -->
              <div x-show="appTab === 'notifications'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Centre de notifications</h2>
                  </div>
                  <div class="list">
                    <template x-for="ann in announcements" :key="ann.id">
                      <div class="list-item" style="border-left: 3px solid var(--primary);">
                        <div>
                          <strong x-text="ann.title"></strong>
                          <span x-text="ann.content"></span>
                        </div>
                      </div>
                    </template>
                    <div class="list-item">
                      <div>
                        <strong>Bienvenue sur la plateforme G10</strong>
                        <span class="muted">Votre compte d'adhésion a été initialisé.</span>
                      </div>
                    </div>
                  </div>
                </section>
              </div>

              <!-- M45 : Support technique (Interactivité temps réel avec l'admin) -->
              <div x-show="appTab === 'support'">
                <section class="columns">
                  <div class="card panel">
                    <div class="section-head">
                      <h2>Ouvrir un ticket d'assistance</h2>
                    </div>
                    <form @submit.prevent="createTicket()">
                      <div class="field">
                        <label>Sujet de la demande</label>
                        <input x-model="newTicketSubject" required placeholder="Ex: Problème de chargement de carte">
                      </div>
                      <div class="field">
                        <label>Message explicatif</label>
                        <textarea x-model="newTicketMessage" required placeholder="Décrivez votre problème..."></textarea>
                      </div>
                      <button class="btn primary full" type="submit">Envoyer au support</button>
                    </form>
                  </div>

                  <div class="card panel">
                    <div class="section-head">
                      <h2>Historique de mes requêtes</h2>
                    </div>
                    <div class="list">
                      <template x-for="ticket in tickets" :key="ticket.id">
                        <div class="list-item" style="display:block;">
                          <div style="display:flex; justify-content:space-between; align-items:center;">
                            <strong x-text="'Ticket #' + ticket.id + ' : ' + ticket.subject"></strong>
                            <small style="text-transform:uppercase; font-weight:700;" x-text="ticket.status"></small>
                          </div>
                          
                          <div style="background:var(--surface-2); padding:10px; border-radius:8px; margin-top:8px;">
                            <template x-for="msg in ticket.messages" :key="msg.id">
                              <p style="font-size:11px; margin:4px 0;"><b x-text="msg.sender_name + ' : '"></b> <span x-text="msg.message"></span></p>
                            </template>
                          </div>

                          <div style="margin-top:10px;" x-show="ticket.status === 'open'">
                            <div style="display:flex; gap:6px;">
                              <input x-model="replyMessage" placeholder="Rédiger votre réponse..." style="flex:1; padding:8px; border:1px solid var(--line); border-radius:8px;">
                              <button class="btn primary" @click="activeTicket = ticket; replyTicket()">Répondre</button>
                            </div>
                          </div>
                        </div>
                      </template>
                    </div>
                  </div>
                </section>
              </div>

              <!-- M46 : FAQ / Base de connaissances -->
              <div x-show="appTab === 'faq'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Foire Aux Questions - G10</h2>
                  </div>
                  <div class="list">
                    <div class="list-item" style="display:block;">
                      <strong>Comment s'effectue le rattachement géographique ?</strong>
                      <p style="font-size:12px; margin-top:4px;" class="muted">Lors de votre inscription, vous devez choisir votre continent, pays, ville de résidence puis l'antenne locale correspondante.</p>
                    </div>
                    <div class="list-item" style="display:block;">
                      <strong>Comment obtenir mon certificat d'études ?</strong>
                      <p style="font-size:12px; margin-top:4px;" class="muted">Vous devez compléter l'ensemble des leçons d'un cours d'Académie puis obtenir un score parfait lors du quiz d'évaluation.</p>
                    </div>
                  </div>
                </section>
              </div>

              <!-- M47 : Paramètres de compte -->
              <div x-show="appTab === 'settings_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Paramètres du compte d'adhésion</h2>
                  </div>
                  <form @submit.prevent="alert('Préférences générales sauvegardées.')">
                    <div class="field">
                      <label>Langue de l'interface</label>
                      <select>
                        <option value="fr">Français</option>
                        <option value="en">English</option>
                      </select>
                    </div>
                    <div class="field">
                      <label>Thème visuel par défaut</label>
                      <select x-model="darkMode" @change="localStorage.setItem('theme', darkMode ? 'dark' : 'light'); document.documentElement.classList.toggle('night', darkMode);">
                        <option :value="false">Thème Clair</option>
                        <option :value="true">Thème Sombre</option>
                      </select>
                    </div>
                    <button class="btn primary" type="submit">Enregistrer</button>
                  </form>
                </section>
              </div>

              <!-- M48 : Sécurité de session -->
              <div x-show="appTab === 'security_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Sécurité & Double Facteur</h2>
                  </div>
                  <form @submit.prevent="alert('Mot de passe mis à jour avec succès.');">
                    <div class="field">
                      <label>Changer de mot de passe</label>
                      <input type="password" required placeholder="Nouveau mot de passe">
                    </div>
                    <button class="btn primary" type="submit">Mettre à jour mon mot de passe</button>
                  </form>
                </section>
              </div>

              <!-- M16 : Confidentialité des données -->
              <div x-show="appTab === 'privacy_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Paramètres de confidentialité</h2>
                  </div>
                  <form @submit.prevent="alert('Réglages de confidentialité appliqués.');">
                    <label class="plan">
                      <span>
                        <strong>Rendre mon profil public sur l'annuaire</strong>
                        <small>Permet aux autres membres de l'antenne de vous contacter.</small>
                      </span>
                      <input type="checkbox" checked>
                    </label>
                    <button class="btn primary" type="submit" style="margin-top:12px;">Enregistrer les préférences</button>
                  </form>
                </section>
              </div>

              <!-- M02 : Langue -->
              <div x-show="appTab === 'lang_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Langue de l'interface</h2>
                  </div>
                  <div style="display:grid; gap:8px;">
                    <button class="btn" :class="onboardingLang === 'fr' ? 'primary' : 'ghost'" @click="onboardingLang = 'fr'; alert('Langue configurée sur : Français');">Français (FR)</button>
                    <button class="btn" :class="onboardingLang === 'en' ? 'primary' : 'ghost'" @click="onboardingLang = 'en'; alert('Language configured on : English');">English (EN)</button>
                  </div>
                </section>
              </div>

              <!-- M25 : Thème & Apparence -->
              <div x-show="appTab === 'appearance_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>Thème & Apparence visuelle </h2>
                  </div>
                  <div style="display:grid; gap:8px;">
                    <button class="btn" :class="!darkMode ? 'primary' : 'ghost'" @click="darkMode = false; localStorage.setItem('theme', 'light'); document.documentElement.classList.toggle('night', false);">Mode Jour</button>
                    <button class="btn" :class="darkMode ? 'primary' : 'ghost'" @click="darkMode = true; localStorage.setItem('theme', 'dark'); document.documentElement.classList.toggle('night', true);">Mode Nuit (Sombre)</button>
                  </div>
                </section>
              </div>

              <!-- M50 : À propos, CGU, Mentions légales -->
              <div x-show="appTab === 'about_tab'">
                <section class="card panel">
                  <div class="section-head">
                    <h2>À propos & Mentions légales</h2>
                  </div>
                  <div style="font-size:13px; line-height:1.6;" class="muted">
                    <p><b>G10 International Community v1.1.0</b></p>
                    <p>Cette application est la propriété exclusive du réseau de gouvernance territoriale G10. Tous droits de portabilité et de protection des informations de profil sont régis par les chartes de confidentialité d'origine.</p>
                  </div>
                </section>
              </div>

            </main>
          </section>
        </div>

        <!-- BARRE DE NAVIGATION INFÉRIEURE MOBILE (Responsive 720px) -->
        <nav class="mobile-nav">
          <button :class="appTab === 'feed' ? 'active' : ''" @click="appTab = 'feed'; fetchFeed();">
            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
            <span>Accueil</span>
          </button>
          <button :class="appTab === 'discussions' ? 'active' : ''" @click="appTab = 'discussions'; fetchChannels();">
            <svg class="svg-icon" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>Discussions</span>
          </button>
          <button :class="appTab === 'directory' ? 'active' : ''" @click="appTab = 'directory'; fetchMembers();">
            <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span>Annuaire</span>
          </button>
          <button :class="appTab === 'events' ? 'active' : ''" @click="appTab = 'events'; fetchEvents();">
            <svg class="svg-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/></svg>
            <span>Événements</span>
          </button>
          <button :class="appTab === 'profile' ? 'active' : ''" @click="appTab = 'profile'; loadMyProfile();">
            <svg class="svg-icon" viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/></svg>
            <span>Profil</span>
          </button>
        </nav>

      </div>
    </template>

    <!-- ==========================================
       MODALES DU FLUX CHAT & APPELS (M30-M32)
       ========================================== -->

    <!-- VISUALISEUR DE STATUTS -->
    <div class="modal-backdrop" x-show="showStoryViewer" @click.away="closeStory()">
      <div class="modal" style="background:#000; color:#fff; text-align:center;">
        <div class="modal-head" style="border:0; padding-bottom:15px;">
          <h2 style="color:#fff;" x-text="showStoryViewer ? showStoryViewer.author : ''"></h2>
          <button class="close" style="color:#fff;" @click="closeStory()">×</button>
        </div>
        <div style="margin:15px auto; max-width:100%; height:400px; display:flex; align-items:center; justify-content:center;">
          <img :src="showStoryViewer ? showStoryViewer.media : ''" style="max-height:100%; max-width:100%; border-radius:10px;">
        </div>
        <p x-text="showStoryViewer ? showStoryViewer.content : ''" style="margin-top:15px; font-size:14px;"></p>
      </div>
    </div>

    <!-- ANNUAIRE FLOTTANT -->
    <div class="modal-backdrop" x-show="showFloatingDirectory" @click.away="showFloatingDirectory = false">
      <div class="modal">
        <div class="modal-head">
          <h2>Démarrer une discussion</h2>
          <button class="close" @click="showFloatingDirectory = false">×</button>
        </div>
        <div class="field" style="margin: 15px 0;">
          <input type="text" x-model="searchMemberQuery" placeholder="Rechercher un membre…">
        </div>
        <div class="list" style="max-height: 320px; overflow: auto;">
          <template x-for="mem in searchedMembers()" :key="mem.id">
            <div class="list-item" style="justify-content:space-between; align-items:center;">
              <div style="display:flex; align-items:center; gap:10px;">
                <span class="avatar">
                  <span x-text="getInitials(mem.fullname)"></span>
                </span>
                <div>
                  <strong x-text="mem.fullname"></strong>
                  <span x-text="mem.profession"></span>
                </div>
              </div>
              <div style="display:flex; gap:6px;">
                <button class="btn primary" style="font-size:11px; padding:6px 10px;" @click="selectPartner(mem.id, mem.fullname); showFloatingDirectory = false; discussionsSubTab = 'active_chat'">DM</button>
                <template x-if="activeGroupId">
                  <button class="btn ghost" style="font-size:11px; padding:6px 10px;" @click="selectedMemberToInvite = mem.id; inviteMemberToGroup(); showFloatingDirectory = false;">Ajouter</button>
                </template>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- MÉDIATHÈQUE -->
    <div class="modal-backdrop" x-show="showMediaModal" @click.away="showMediaModal = false">
      <div class="modal">
        <div class="modal-head">
          <h2>Médiathèque de discussion</h2>
          <button class="close" @click="showMediaModal = false">×</button>
        </div>
        <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:10px; margin:15px 0;">
          <img src="https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=120" style="width:100%; border-radius:8px; aspect-ratio:1/1; object-fit:cover;">
          <img src="https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?w=120" style="width:100%; border-radius:8px; aspect-ratio:1/1; object-fit:cover;">
          <div style="background:var(--surface-2); display:grid; place-items:center; border-radius:8px; font-weight:700;">PDF</div>
        </div>
        <button class="btn primary full" @click="alert('Envoi du fichier simulé.'); showMediaModal = false;">Partager un fichier</button>
      </div>
    </div>

    <!-- APPELS SIMULÉS -->
    <div class="modal-backdrop" x-show="showCallModal" @click.away="showCallModal = false">
      <div class="modal" style="text-align:center; background:linear-gradient(135deg, var(--primary-2), var(--primary)); color:#fff;">
        <div class="modal-head" style="border:0; padding-bottom:20px;">
          <h2 style="color:#fff;" x-text="callType === 'video' ? 'Appel vidéo' : 'Appel audio'"></h2>
          <button class="close" style="color:#fff;" @click="showCallModal = false">×</button>
        </div>
        <span class="avatar large" style="margin:20px auto;">
          <span x-text="getInitials(activePartnerName)"></span>
        </span>
        <h3 x-text="activePartnerName"></h3>
        <p class="muted" style="color:#d7e1ff; margin-bottom:30px;" x-text="callingState"></p>
        <button class="btn danger" style="padding:12px 35px; border-radius:99px;" @click="showCallModal = false">Raccrocher</button>
      </div>
    </div>

    <!-- SÉLECTEUR DE THÈME FLOTTANT -->
    <button id="theme-toggle" class="theme-fab" type="button" aria-label="Changer de thème" @click="toggleTheme()" x-text="darkMode ? '☀' : '☾'"></button>

  </div>
</body>
</html>