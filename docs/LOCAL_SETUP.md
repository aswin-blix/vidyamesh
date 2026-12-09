# Running Vidyamesh on your own computer

This guide takes you from a fresh checkout to a running copy of Vidyamesh with demo schools, people and data. It covers the first setup, starting it each day, what to try, updating after new code, and fixes for common problems.

Vidyamesh is one Laravel project. The API is Laravel; the web app is Vue 3 in `resources/js`. The databases and other services run in Docker.

## 1. What you need

| Tool | Version | Notes |
|---|---|---|
| PHP | 8.3 or newer (CI uses 8.4) | With the extensions `pdo_pgsql`, `intl`, `bcmath`, `gd`, `zip` and `sodium` |
| Composer | 2 | PHP packages |
| Node.js | 22 or newer | The web app and the browser tests |
| Docker | Docker Desktop or another Docker engine with Compose | Runs PostgreSQL, Redis, Gotenberg, Mailpit and SeaweedFS |
| Git | any recent | |

On a Mac with Homebrew, `brew install php composer node` installs the first three, and Docker Desktop comes from docker.com. Check with:

```sh
php -v && php -m | grep -E 'pdo_pgsql|intl|bcmath|gd|zip|sodium'
composer -V
node -v
docker compose version
```

You do not need PostgreSQL, Redis or anything else installed on the computer itself. Docker runs them on high port numbers (55432, 56379 and so on) so they do not clash with copies you may already have.

## 2. First-time setup

Run these from the repository's root folder.

**Step 1. Start the services.**

```sh
docker compose up -d --wait
```

This starts PostgreSQL 16, Redis 7, Gotenberg (makes PDFs), Mailpit (catches outgoing email) and SeaweedFS (stores uploaded files). `--wait` returns once all of them are healthy. The first run downloads the images, which takes a few minutes. PostgreSQL creates the three database users and the test databases itself on first start.

**Step 2. Install and prepare the app.**

```sh
composer setup
```

This does the following, in order:
1. Installs the PHP packages.
2. Copies `.env.example` to `.env` if there is no `.env` yet.
3. Creates the app key.
4. Runs the migrations.
5. Creates the files bucket in SeaweedFS.
6. Installs the JavaScript packages.
7. Builds the web app.

The `.env` it copies already points at the Docker services, so nothing needs editing.

**Step 3. Load the demo data.**

```sh
php artisan db:seed
```

This loads trusts, schools, people, plans and each school's setup (section 4 lists what is in it). It refuses to run in production. Running it twice does no harm.

**Step 4. Install the browser for the browser tests** (only if you will run them):

```sh
npx playwright install chromium
```

## 3. Starting it each day

Start the services, then the app. Each long-running command needs its own terminal.

| Terminal | Command | What it does | Needed for |
|---|---|---|---|
| 1 | `docker compose up -d --wait` | Starts the services (returns at once if they are already running) | Everything |
| 1 | `php artisan serve` | The app on port 8000 | Everything |
| 2 | `npm run dev` | Reloads pages as you edit the web app | Only while changing files in `resources/js` |
| 3 | `php artisan queue:work --queue=critical,messaging,imports,default` | Runs background jobs: sign-in codes first, then messages, imports, file checks | Emails, the bell, sign-in codes, imports, uploaded files |
| 4 | `php artisan schedule:work` | Runs the scheduled tasks, such as nightly summaries and reminders | Anything on a timetable |

Without `npm run dev`, the app serves the last `npm run build`. After you pull new web app code, run `npm run build` again or keep `npm run dev` running.

To stop: press Ctrl+C in each terminal, then `docker compose stop`. Your data stays in Docker volumes until you remove them.

## 4. Opening it and signing in

**Every school has its own address.** Locally the addresses end in `.vidyamesh.localhost:8000`. Browsers send every `*.localhost` name to your own computer, so you don't need to edit a hosts file or set up DNS. Opening `localhost:8000` on its own shows no school.

| Address | What it is |
|---|---|
| `http://sri-vidya-chennai.vidyamesh.localhost:8000` | Sri Vidya, Chennai campus |
| `http://sri-vidya-madurai.vidyamesh.localhost:8000` | Sri Vidya, Madurai campus |
| `http://sri-vidya-trust.vidyamesh.localhost:8000` | The Sri Vidya trust itself (group level) |
| `http://bharathi-coimbatore.vidyamesh.localhost:8000` | Bharathi, Coimbatore: another trust's school |
| `http://admin.vidyamesh.localhost:8000` | The Super Admin console |
| `http://app.vidyamesh.localhost:8000` | The mobile app's API (with an `X-School` header) and the public sign-up form |

### Demo people

Every password is `Vidyamesh-Demo-2027`.

| Person | Sign in at | Login | What they can do |
|---|---|---|---|
| Priya Raghavan | Chennai | `9876543210` or `priya@srividya.example` | School Admin at Chennai: admits students, and try **Manage roles**; Class Teacher at Madurai (choose **Open** next to Madurai) |
| Divya Krishnan | Chennai | `divya@srividya.example` | Class Teacher at Chennai and a Languages teacher: sees only the students of the sections she teaches, her class's guardians, and her own staff record (profile menu → My staff record) (decision 103) |
| Karthik Subramanian | Chennai | `karthik@srividya.example` | Accountant at Chennai: sees students and staff, and staff PAN and bank accounts (decision 101); keeps the books of account (decision 110) and sets up fee heads and structures (decisions 111 and 112); deposits cheques in **Cheques** and records them cleared or bounced, with the ₹500 bounce charge (decision 122); sees every counter's day-end closing and records cash taken to the bank in **Day-end closing**, and hears of any difference in the cash counted (decision 123); connects the trust's payment gateway in **Online payments** (decision 124) |
| Meenakshi Sundaram | Chennai | `meenakshi@srividya.example` | Principal at Chennai: also sees and changes students' medical details; approves locking a month of the books and fee structures in **My approvals** |
| Selvi Rajan | Chennai | `selvi@srividya.example` | Cashier at Chennai: opens a counter session in **Collect fees**, takes payments and issues receipts, and sees the receipts of their own sessions (decision 120), and asks to cancel one, which Karthik approves in **My approvals** (decision 121). Karthik can take fees too, and choose which dues a payment settles. At day end, **Close counter** counts the cash note by note; a difference needs a reason (decision 123) |
| Mary Joseph | Chennai | `mary@srividya.example` | Nurse at Chennai: the basic view of students (name, photo, class, roll) with their medical details |
| Ramesh Kumar | Chennai | `9123456780` | Parent; choose **One-time code** |
| Lakshmi Narayanan | Sri Vidya trust | `lakshmi@srividya.example` | Group Admin of the trust: legal entities, bank accounts, the subscription |
| Arun Prakash | Bharathi | `arun@bharathi.example` | Principal at a school with nothing set up yet: try the setup wizard |
| Meena Iyer | Console | `meena@vidyamesh.example` | Super Admin. Must set up two-step sign-in first, with an authenticator app |

A person signs in only at a school where they are a member. For example, Divya and Karthik cannot sign in at Madurai.

**One-time codes:** no SMS provider is set up, so sign-in and sign-up codes are written to `storage/logs/laravel.log`. Search it for the newest code. The queue worker (terminal 3) must be running.

**Emails** (password reset, sign-up, welcome, and the receipt or bounced-cheque message sent to a guardian who has an email address) arrive in Mailpit at http://localhost:58025.

### What the demo schools hold

| School | Setup |
|---|---|
| Sri Vidya, Chennai | Academic years 2025-26 (closed), 2026-27 (current, three terms) and 2027-28 (planned). LKG to Class 12, with Science, Commerce and Humanities streams. 28 sections, 15 subjects with what each class takes, 6 batches. A 2026-27 calendar with Tamil Nadu holidays, off on Sundays and the second Saturday. 364 students, 13 in each section, numbered 0001 to 0364 in the order they joined, some as far back as LKG eight years ago. Roll numbers, houses, subject choices and batch members in every section but Class 6 B. A father and a mother for every student, about one in seven a brother or sister of another, one family with a child at each campus, and one father under a custody restriction. Medical details for about one student in ten; a pickup person for about one in fifteen |
| Sri Vidya, Madurai | 2026-27 (current). LKG to Class 10 in a morning English-medium and an afternoon Tamil-medium shift sharing classrooms. 24 sections, the same subjects, 5 batches. A calendar off on Sundays and the second and fourth Saturdays. 240 students, 10 in each section; the Tamil-medium students' names are also in Tamil. Roll numbers, houses, subject choices and batch members in every section. A father and a mother for every student |
| Bharathi, Coimbatore | Nothing set up, so you can try the setup wizard, academic years, classes and the rest from the start |
| Both trusts | Sri Vidya on the Standard plan, paid until 31/03/2028, with two legal entities; Bharathi on a Basic trial |

### Things worth trying

- **School setup:** as Arun at Bharathi, follow **Set up your school**, then add an academic year, the usual classes (and the usual streams, houses, subjects, a run of rooms and the usual holidays, decision 91), sections, subjects (or **Use the CBSE plan** on Subjects of each class, decision 93), batches and the school calendar.
- **School structure:** as Priya at Chennai, open **Settings → School calendar** and choose a class to see its working days.
- **Students:** as Priya at Chennai, open **Students**, choose a section or search by name (also in Tamil) or admission number, and **Admit a student**.
- **Guardians:** as Priya at Chennai, open a student: **Guardians** lists the father and mother, and **Brothers and sisters** those who share one. **Add a guardian** starts from the mobile number and offers the guardians the trust already has with it. Open **Guardians** in the menu for the list and each family view; one Chennai family also has a child at Madurai (decision 94).
- **Documents, pickup persons and medical details:** as Priya at Chennai, open a student to add a certificate with its file and mark it verified, or a pickup person with a photo. As Meenakshi (Principal), **Show medical details** on a student's page; each look is written to the audit log (decision 95).
- **Filters and export:** as Priya at Chennai, on **Students** filter by gender, category, house, "Show only" (RTE, disability, admitted this year) or "Missing" (Aadhaar, APAAR ID, PEN and others), or type an APAAR ID or PEN in the search. **Export** downloads the list as filtered, in Excel or CSV; each export is in the audit log. As Mary (Nurse), the same list shows only names, classes and roll numbers, and a student's page only the basic details with the medical details (decision 97).
- **Corrections and bulk update:** as Priya at Chennai, tick some students on **Students** and **Change for the selected** (mother tongue, religion, house, RTE and others). On a student's **Change details**, change the name, date of birth or category: you are asked why, and the correction waits for the Principal. Sign in as Meenakshi (Principal), open **My approvals** and approve or reject it (decision 98).
- **Staff:** as Priya at Chennai, **Staff** lists the 34 working staff (and one relieved, under Status). **Add staff** takes the next employee number; a member's page has **Change details** and **Relieve**. **Departments and designations** (in Settings) adds, renames and archives them, or ticks the usual ones (decision 100).
- **Qualifications, documents, PAN and bank:** as Priya, on **Staff** choose **Needs attention → Police verification not done**, open someone, and add a qualification (such as CTET Paper II) or a document (a police verification certificate sets the date). As Karthik (Accountant), open Meenakshi Sundaram: **Show the full numbers** shows her PAN and account (logged), and **Change details** asks for his password (decision 101).
- **Class teachers and subjects:** as Priya, open **Class teachers and subjects** under Staff. Class 6 B at Chennai has no teachers yet: open it, choose a class teacher and subject teachers, and save. **Batches** and **Workload** are the other tabs; a teacher's page shows **This year's teaching** (decision 102).
- **Staff sign-ins:** as Priya, open a teacher without a sign-in (Staff → Designation: PGT), **Give a sign-in**, tick **Subject Teacher**: the invitation goes to their email, or by SMS (written to the log locally). Sign in as Divya to see a class teacher's view: **Students** lists only her sections, a student of her class shows the guardians, and **My staff record** is in the profile menu (decision 103).
- **Import data:** as Priya, **Import data** (in Settings) → **Students with parents**: **Download the template**, fill a few rows (class and section of 2026-27, such as Class 2 and A), and **Import a file**. Match the columns, read the rows to fix, **Import N rows**, then **Take this import back** to cancel them again (decision 104). **Staff** works the same way: designations and departments by their names in Departments and designations (decision 105).
- **Leaving and re-admission:** as Priya at Chennai, open a student: **Leaving and coming back** has **Withdraw or strike off** (withdrawn by the parents, or struck off) with a date and a reason. The student leaves the class lists; **Students → Show only → Who left this year** finds them, and **Re-admit** puts them back in a section, with the same admission number (decision 106).
- **Transfer certificate:** as Priya at Chennai, open a student: **Transfer certificates → Prepare a TC**, choose English, Tamil or Hindi, fill the reason and send it. Sign in as Meenakshi (Principal), open **My approvals** and approve it: the TC is numbered (TC/0001), its PDF opens from the student's page, the student is transferred, and **TC register** (in the menu) lists it. **Ask to cancel** goes to Meenakshi too; a cancelled TC's QR code then says cancelled (decision 107). The default layouts can be changed under **Document templates**.
- **Registers:** as Priya at Chennai, open **Registers** (in the menu, or **Print the TC register** on the TC register). The Admission and Withdrawal Register of 2026-27 downloads as a PDF; choose Tamil or Hindi, or other dates. A student withdrawn and re-admitted, or whose name was corrected, shows it under Remarks and amendments. Settings → Document templates changes both layouts.
- **Year-end promotion:** as Priya at Chennai, open **Year-end promotion** (in the menu). 2027-28 is already planned: **Copy sections** (and subjects, batches, teachers) into it, open a section such as Class 9 B, change the exceptions (**Keep back**, **Decide later**) and save. The students stay in 2026-27's lists marked promoted or kept back, and have a 2027-28 enrollment. **Take back** (with a reason) undoes a save until 2027-28's roll numbers or other changes are given. Class 12's students **Pass out** and become alumni. The last step opens 2027-28, makes it current and closes 2026-27: on a demo database you want to keep using as it is, stop before it (decision 108).
- **Books of account:** as Karthik (Accountant) at Chennai, open **Books of account** in the menu. The trust's books are set up for 2027-28, the year they start; **Chart of accounts** shows the template with its two bank accounts. **Set up the books** of Sri Vidya Transport Services (no basis chosen yet, so nothing can be posted to them), add an account under Income, and **Lock** April 2026 with a reason: Meenakshi (Principal) approves it in **My approvals**, and the month is locked for good. Months are locked in order, after they end. Nothing is posted yet: fee postings come with Phase 4a M1 part B (decision 110).
- **Fee heads:** Fees is on at Chennai (off at Madurai; Bharathi's plan does not include it). As Karthik (Accountant) at Chennai, open **Fee heads** in the menu: the nine usual heads, collected for the trust into its State Bank of India account, each entered in an account of the trust's books (a caution deposit in 2130 Caution Deposits, as money owed). **Add a fee head** or a group under **Groups**; a head is archived, never deleted, and can be brought back. **Add the usual fee heads** adds any of the nine a school does not have.
- **Fee structures:** as Karthik, open **Fee structures**: 2026-27 has a structure for new admissions and one per group of classes, approved by Meenakshi, and Classes 11 and 12 still a draft. Open a draft to add fee heads (split by term, quarter or month) and change installments, then **Ask for approval**; Meenakshi approves in **My approvals** and it becomes final. An approved one can be **revised** (the revision replaces it once approved) or **copied** into 2027-28. Students get the approved structures for their class at once (decision 113).
- **Students' fees:** as Karthik, open **Students' fees** and choose a section: each student with the structures that apply and what they pay for the year. Open a student for each installment, what is charged and why, and the optional fees. LKG to Class 7 take the Activity Fee; Class 8's choices are left for you (**Take**, or **Change** to take it from a later day). RTE admissions are under no demo structure. To see pro-rata, admit a student today in a class with an approved structure: their part-year fees start from this month. Approving Classes 11 and 12 as Meenakshi gives those students their plans. A development database needs `php artisan migrate`, `php artisan access:sync` and, for the choices, `php artisan db:seed`.
- **Concessions:** as Karthik, open **Concessions**: four younger brothers and sisters have 10% off Tuition Fee (approved at once, under ₹5,000 of the year), a staff member's child has half Tuition Fee and a family in need ₹2,000 off each term (both approved by Meenakshi). **Kinds of concession** lists the usual four. To give one, open a student under **Students' fees** and **Give a concession**: under ₹5,000 off the year it is approved at once; above, it waits in Meenakshi's **My approvals**. **End** stops an approved one after a day. Class 8 has none, for you to try.
- **Dues:** as Karthik, open a student under **Students' fees**: the **Dues** card lists what they owe for each installment, with concessions taken off, what is still to pay and what is overdue; **History** shows what was taken off and reversed. The trust's books start in April 2027, so this year's dues say "No entry: cash basis, or in the opening balances". Take a Class 8 student's Activity Fee and change it to a later day: the due is cancelled, and **Show the cancelled due** brings it back with why. The section list shows each student's **Still to pay**. A development database needs `php artisan migrate`, then `php artisan fees:plans` to raise the dues (the same runs every night at 02:30, and `php artisan fees:accruals` at 03:00).
- **Late fee rules:** as Karthik, open **Late fee rules**: 2026-27 has "Late payment", ₹10 a day after 7 grace days, at most ₹500, on every fee head, with what it would charge for 8 to 90 days late. **Charge late fees now** charges each overdue due with something left to pay its late fee, as a due of its own owed today (decision 117); run it again later and the grown fees replace the earlier ones. A student's **Dues** card shows the late fee an overdue due would be charged until it is. A development database needs `php artisan migrate` and `php artisan access:sync`, and `php artisan db:seed` for the demo concessions and rule.
- **Payments:** as Karthik, open a student under **Students' fees**: the **Payments** card lists what the family paid in the demo (a few days after each due date, by cash, UPI, cheque or NEFT), what each payment settled, what was kept as advance, and the deposits held; a due's **History** shows how it was paid. Six students in ten have paid everything fallen due, two only the first term, one half of it and one nothing; brothers and sisters were paid for together (for example L. Saravanan of Class 7 B has a ₹1,000 advance). There is no screen to take a payment yet: that is the fee counter (M4). Under **Fee heads**, **How payments settle dues** chooses the oldest due date first or the fee head's order of payment first. A development database needs `php artisan migrate` and `php artisan db:seed` (the demo payments).
- **Day-end closing:** as Selvi, take a cash payment in **Collect fees**, then **Close counter**: the dialog shows the cash the drawer should hold and asks how many of each note and coin you counted; a different total needs a reason, and Karthik gets a message (in-app and in Mailpit). As Karthik, **Day-end closing** lists the sessions with the cash expected and counted, the trust's cash in hand (the demo's last week of cash is still there; older days were deposited the next day), and **Record deposit** takes the bank account, amount, the bank's slip number and an optional photo of the slip (decision 123). The trust's books start in April 2027, so nothing is posted.
- **Online payments:** as Karthik, open **Online payments**: the trust is connected to the **test gateway**, which takes no money (decision 124). **Change keys** checks keys before keeping them: with the test gateway, a key ID starting `wrong` is refused. To try real Razorpay, create a Razorpay test account, copy its `rzp_test_…` key ID and secret from Account & Settings → API keys, and choose Razorpay. The secrets are never shown again. Families paying online comes with M5 part B.
- **Opening balances and arrears:** as Karthik, open **Import data**: **Opening fee balances** takes a spreadsheet of admission number, fee head, what it was for, amount owed and due date (**Download the template** shows the columns). Each row becomes a due of the student's current year, marked "Owed before the school moved to Vidyamesh", with no entry in the books (the trust's books start in April 2027, so the due date must be before then); a row twice, already imported, or after the books start is refused, and one the fee structures already charge up to that day is flagged. **Take this import back** cancels the dues while nothing is paid on them. Arrears (unpaid dues of an earlier year) show on a later year's student page under **Arrears** and in the section list's **Arrears** column; the demo has fees only this year, so there are none to see yet. Each night at 04:00 `php artisan fees:controls` checks what Fees put in the books against the fee records and tells the people who keep the books of any difference; the demo trust's books have not started, so it has nothing to check. A development database needs `php artisan migrate` and `php artisan access:sync` (the Accountant's import permissions).
- **Charges, waivers and write-offs:** as Karthik, open a student under **Students' fees**: **Add a charge** charges them on a charge or fine head (the first Class 5 student has a ₹150 replacement ID card); a due's **Actions** menu has **History**, **Waive** (fines and charges), **Write off** and, for a charge by hand, **Cancel the charge**. A waiver of ₹500 or less is approved at once; above it waits for another Accountant, and the demo has only Karthik, so try ₹500 or less. A write-off waits in Meenakshi's **My approvals**. A development database needs `php artisan migrate`, `php artisan access:sync` and `php artisan db:seed` (for the ID card head and charge).
- **Search:** press Ctrl+K (⌘K on a Mac) or the **Search** button in the top bar, and type part of a student's or guardian's name, an admission number or part of a mobile number; arrow keys and Enter open one. Mary (Nurse) finds students only (decision 99).
- **Full Aadhaar number:** as Priya at Chennai, open **Modules** in the menu and switch on **Full Aadhaar number** under Students (it is off in every school to begin with). Then **Change details** on a student asks for the whole 12-digit number; a mistyped digit is refused. On the student's page it shows as XXXX-XXXX-1234, and **Show the full number** shows it whole; each look is written to the audit log. Meenakshi (Principal) does not see it whole. Switch it off again with a reason: the numbers are kept but no longer shown (decision 96). For a number to type that passes the check, use 5274 1936 5085.
- **Class lists:** as Priya at Chennai, open **Class lists**. Class 6 B is left undone: number its roll, fill in houses and choose each student's second language; add students to a batch; on a student's page, change this year's details or move them to another section, and see the history (decision 92). Add a field of the school's own under **Settings → Custom fields**, and change how admission numbers look under **Settings → Number series**.
- **Sign-up of a new school:**
  1. Open `http://app.vidyamesh.localhost:8000/sign-up`, fill in the form, and open the link in Mailpit.
  2. As Meena in the console, approve it under **Sign-ups**.
  3. The welcome email in Mailpit has the new administrator's link to choose a password.
  The queue worker must be running, because it checks the uploaded documents.
- **The console:** as Meena, look at each school's go-live checklist under **Implementation**. **Sign in as** next to a school (on its organization's page) opens a support session in a new tab. Message figures on the console's home page appear after `php artisan usage:summarise`.
- **Messages:** SMS, WhatsApp and calls cost credit. Give a school some with `php artisan messaging:topup sri-vidya-chennai sms 500 --note="Local testing"`. The fake driver writes each message to the log instead of sending it. A number ending in 0000 is treated as wrong, and one ending in 1111 never reports delivery.
- **Live updates:** set `BROADCAST_CONNECTION=reverb` in `.env` and run `php artisan reverb:start` in another terminal. The bell then changes at once instead of checking every minute.
- **Screen components:** after signing in, `/dev/components` on any school's address shows the gallery (local only).

## 5. After pulling new code

```sh
composer install          # if composer.lock changed
npm install               # if package-lock.json changed
php artisan migrate       # new tables and columns
php artisan access:sync   # new permissions, default roles and plan features
npm run build             # unless npm run dev is running
```

New demo data in a later change is added by running `php artisan db:seed` again. Parts already loaded are skipped, so a school that already has classes does not get the new structure data. If the files bucket is missing, `php artisan files:prepare-bucket` creates it.

## 6. Running the checks

```sh
composer lint                   # code style (Pint); vendor/bin/pint fixes it
composer analyse                # static analysis (Larastan, level 8)
composer test                   # tests (Pest)
npm run lint                    # ESLint
npm run i18n:check              # English, Tamil and Hindi have the same keys
npm run build && npm run size   # build and the bundle-size budget
npm run build && npm run e2e    # browser journeys (Playwright)
```

- Tests use the PostgreSQL database `vidyamesh_test` (never SQLite) with the real database users. They also need the Docker services, because they use the real Gotenberg and the `vidyamesh-test` files bucket.
- The browser journeys start their own server on port 8010 with the `vidyamesh_e2e` database, which they reset each run. Your development data is not touched.
- The same checks run on GitHub Actions for every push and pull request.

## 7. Local services

| Service | Address | Sign-in |
|---|---|---|
| App and API | `http://{school}.vidyamesh.localhost:8000` (API under `/api/v1`) | Demo people above |
| System status page | http://localhost:8000/status | |
| Health check | http://localhost:8000/api/v1/health | |
| Mailpit (sent email) | http://localhost:58025 (SMTP on port 51025) | |
| PostgreSQL | `localhost:55432`, database `vidyamesh` | Password `secret`. Users: `vidyamesh_app` (the application; cannot get round row-level security), `vidyamesh_platform` (the console), `vidyamesh_owner` (migrations) |
| Redis | `localhost:56379` | |
| Gotenberg (PDF) | http://localhost:53000 | |
| SeaweedFS (files, S3 API) | http://localhost:58333 | Access key `vidyamesh`, secret `vidyamesh-local-secret` |

Uploaded files are not virus-scanned locally (`FILES_SCANNER=skip` in `.env`); servers use ClamAV.

To look at the data with a database tool, connect as `vidyamesh_owner`, which sees every school's rows. As `vidyamesh_app` you see none, because row-level security shows a school's rows only inside that school's context, which the app sets on each request.

## 8. When something goes wrong

| Problem | Fix |
|---|---|
| `docker compose up` says a port is already in use | Another program uses that port. Stop it, or choose another port in `.env`, for example `FORWARD_DB_PORT=55433` together with `DB_PORT=55433`. The other ports are `FORWARD_REDIS_PORT`, `FORWARD_GOTENBERG_PORT`, `FORWARD_MAILPIT_SMTP_PORT`, `FORWARD_MAILPIT_UI_PORT` and `FORWARD_S3_PORT`. Update the matching address in `.env` too |
| `php artisan serve` says port 8000 is in use | Another copy is already running. Use it, or start one on another port with `APP_URL=http://localhost:8011 php artisan serve --port=8011` and open the school addresses on 8011. Port 8010 belongs to the browser tests |
| `could not find driver` or a missing PHP class | A PHP extension is missing; see section 1 |
| `localhost:8000` shows no school | Open a school's own address, such as `sri-vidya-chennai.vidyamesh.localhost:8000` |
| Sign-in fails with the right password | The person is not a member of that school; see the table in section 4 |
| No sign-in code arrives | Codes go to `storage/logs/laravel.log`, not to a phone, and the queue worker (terminal 3) must be running |
| No email in Mailpit | Start the queue worker; emails are sent from the queue |
| A page shows "Nothing here for your role yet" | That role has no permissions in the current build, such as the Accountant until the fee module |
| A new menu item or permission is missing after a pull | Run `php artisan migrate` and `php artisan access:sync`, then sign in again |
| `php artisan db:seed` stops with "No query results for model [App\Modules\SchoolSetup\Models\AcademicYear]" | A school has an academic year made by hand but none marked current, so the demo years were skipped and the students have no year to join. Start the development database again with `php artisan migrate:fresh --seed` and then `php artisan fees:plans` (this removes everything made by hand), or make that year current under **Academic years** and run `php artisan db:seed` again (then the demo has no 2025-26 or 2027-28) |
| Pages look old after a pull | Run `npm run build`, or keep `npm run dev` running |
| Uploads fail, or "bucket does not exist" | Run `php artisan files:prepare-bucket` while Docker is running |
| Browser tests fail with database `vidyamesh_e2e` does not exist | Your PostgreSQL volume is older than that database. Create it once with `PGPASSWORD=secret psql -h 127.0.0.1 -p 55432 -U vidyamesh_owner -d vidyamesh -f infra/docker/postgres/init/03-e2e-database.sql` |
| Browser tests say port 8010 is in use | A previous run's server is still running; stop it |

## 9. Showing it to someone through a public link

Your computer can serve one school at a public address through a Cloudflare tunnel, for a demo. Vidyamesh finds a school by the address it is opened at, from its own list, so the public address is added to the school as one of its own domain names (decision 72), next to its `.vidyamesh.localhost` one, which keeps working. You need a domain whose DNS is in your Cloudflare account and `cloudflared` (`brew install cloudflared`). Use a name one level under your domain, such as `vidyamesh-demo.example.dev`: Cloudflare's free certificate covers only that level.

**Once (setting it up)**

1. **Add the address to the school.** In the console (`http://admin.vidyamesh.localhost:8000`, as Meena, with two-step sign-in), open the school, add the domain, and note the TXT record it asks for. Or, in a terminal:
   ```bash
   php artisan tinker --execute='$s = App\Platform\Tenancy\Models\School::on("platform")->where("slug","sri-vidya-chennai")->first(); echo app(App\Platform\Console\Domains\CustomDomains::class)->add($s, "vidyamesh-demo.example.dev")->verification_token;'
   ```
   The trust's plan must allow custom domains (`custom_domains`); without a subscription it does.
2. **Prove you own the name.** In Cloudflare, **DNS → Records → Add record**: type **TXT**, name `_vidyamesh.vidyamesh-demo`, content the token. Then mark the domain verified: **Check** in the console, or
   ```bash
   php artisan tinker --execute='$d = App\Platform\Tenancy\Models\Domain::on("platform")->where("host","vidyamesh-demo.example.dev")->first(); var_dump(app(App\Platform\Console\Domains\CustomDomains::class)->verify($d));'
   ```
   `true` means verified. DNS can take a few minutes; the hourly `domains:check` also verifies it.
3. **Make the tunnel.**
   ```bash
   cloudflared tunnel login                     # in the browser, choose your domain and Authorize
   cloudflared tunnel create vidyamesh-demo     # prints the tunnel ID and its credentials file
   cloudflared tunnel route dns vidyamesh-demo vidyamesh-demo.example.dev
   ```
   and write `~/.cloudflared/config.yml`:
   ```yaml
   tunnel: <TUNNEL-ID>
   credentials-file: /Users/<you>/.cloudflared/<TUNNEL-ID>.json
   ingress:
     - hostname: vidyamesh-demo.example.dev
       service: http://localhost:8000
       originRequest:
         httpHostHeader: vidyamesh-demo.example.dev
     - service: http_status:404
   ```

**Each demo**

1. Stop `npm run dev` (while it runs, `public/hot` makes pages load scripts from your computer's port 5173), then `npm run build`.
2. In `.env`, set `APP_DEBUG=false` (a fault shows no code or settings) and `ASSET_URL=https://vidyamesh-demo.example.dev` (the page's scripts load over https; without it the browser blocks them), then `php artisan config:clear`. `php artisan serve` restarts by itself when `.env` changes; keep the queue worker running.
3. `cloudflared tunnel run vidyamesh-demo`, and share `https://vidyamesh-demo.example.dev`. Only that school's people can sign in there (for Chennai, Karthik or Priya, with the demo password).

**Afterwards:** Ctrl+C the tunnel; in `.env` put back `APP_DEBUG=true` and remove `ASSET_URL` (while it is set, your local site loads its scripts through the tunnel); `php artisan config:clear`; `npm run dev` again. To remove it all: delete the domain in the console, the TXT and CNAME records in Cloudflare, and `cloudflared tunnel delete vidyamesh-demo`.

**Keep in mind:** anyone with the link can sign in with the demo passwords, which are in this document, so share it only with your audience and stop the tunnel after. It works only while your computer, the app and the tunnel are running. Uploads, photos, PDFs and live updates do not reach the visitor (the file store and the websocket server are on your computer); fees, students, imports and the books do. A database rebuilt with `migrate:fresh --seed` loses the domain: add and verify it again (the TXT record gets a new token).
