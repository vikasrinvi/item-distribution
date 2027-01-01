# Sevarth

Stock and distribution register for free clothes, blankets, bags and other goods.
Laravel 10, PHP 8.1, MySQL. Works without internet. Screens in Hindi and English.

## Install on the factory computer (no internet needed)

You need two things on a USB drive: this folder, and the **XAMPP for Windows installer with PHP 8.1**.

1. Install XAMPP in `C:\xampp`.
2. Copy this folder to `C:\cloth`. Do not put it inside `C:\xampp\htdocs`.
3. In the XAMPP Control Panel, start **MySQL**.
4. Double-click `C:\cloth\setup.bat`.
5. In the XAMPP Control Panel, start (or restart) **Apache**.
6. Open **Sevarth** on the desktop, or `http://localhost:8080`.
7. Sign in with username `admin` and password `admin123`. You must choose a new password at once.

To start by itself with the computer: run the XAMPP Control Panel as administrator and tick **Service** beside Apache and MySQL.

XAMPP's MySQL has no password by default. If you set one, write it in the `.env` file as `DB_PASSWORD` before running `setup.bat`.

## Use from other computers and phones

1. On the main computer, allow port 8080 in Windows Firewall (Inbound rule, TCP 8080, **Private** network only).
2. Find its address with `ipconfig`, for example `192.168.1.10`. Ask your network person to keep this address fixed.
3. On the other device, on the same Wi-Fi or network, open `http://192.168.1.10:8080`.

Never open this port to the internet. PHP 8.1 and Laravel 10 no longer get security fixes.

## First steps

1. **Master data > Departments**: the departments are the tabs of the old Excel sheet (Plain clothes, Woolen clothes, Ganga Jal, Anand note book items, Tiles detail, Anand tee shirt, Mukesh items, Kambal, Anand bag), and each has the items of its tab. The categories are the same. Names and items can be changed.
2. **Administration > Roles and permissions**: change the ready roles, or make your own.
3. **Administration > Users**: give each person a role and at least one department. Workers get a 6-number PIN.
4. **Import and export**: choose *Old distribution workbook*, pick the old Excel file, check the yellow rows, then import.
5. **Stock count**: count the store and correct any difference.
6. **Dispatch master**: add destinations, vehicles and drivers.
7. **Settings**: set the address, the logo and a second backup folder on another drive.

## Hindi / हिंदी

- ऊपर **हिन्दी | English** बटन से भाषा कभी भी बदलें। हर व्यक्ति की भाषा याद रहती है।
- **माल आया**: नया या वापस आया माल। **माल भेजा**: बाहर गया माल। **स्टॉक देखें**: कितना बचा है। **मेरी एंट्री**: आपकी एंट्री और उनकी मंज़ूरी।

## Who sees what

- The **role** decides what a person may do. The **departments** decide which items they may do it with.
- A person can be limited further to some items of the department.
- Every item line has its own **VR number**, for example `GR2612-418`: goods received, year 26, month 12, serial number 418 of that month. `GS` is goods sent and `SC` a stock count; the letters can be changed in Settings. Every entry gets it as soon as it is saved, and keeps it when it is corrected. Numbers are never used twice.
- New goods need the party. The bill number and bill date may stay empty. **Donation > Bulk stock add** is for typing or pasting many lines at once, and **Bulk stock dispatch** does the same for goods sent.
- **Donation > Donate directly** is for goods that were never stocked. It writes one entry of goods received and one of goods sent for the same day, so the stock stays as it is. Correct or cancel the entry of goods sent; the other one follows.
- **Photos** (JPG, PNG, WebP, PDF up to 8 MB) can be added to every entry, stock count, item, category, department, supplier, person, place, vehicle, driver and user. They are in `storage/app/attachments` and in every backup.
- **Goods received > Only where the party is missing** lists old entries without a party.
- **Dashboard** shows findings in plain sentences, a forecast with its tested error, main goods, places, stock that runs out, and unusual entries. It is all worked out on this computer; the methods are named at the foot of the page.
- **Ask your data** understands names from the lists and words for time, place and order, in English and Hindi. It is not an internet AI.
- **Ask AI** is a chat about the register, in Hindi, English or Hindi in English letters. It only reads, and only what the user may see.
  - **Set it up once, with internet:** install Python 3.10 or newer from python.org (tick "Add python.exe to PATH") and double-click `ai-setup.bat`. It puts Python's libraries in `ai/venv`; nothing else on the computer changes. On Linux: `python3 -m venv ai/venv && ai/venv/bin/pip install -r ai/requirements.txt`. Then **Settings > Assistant (AI)** says that it is ready. Copy no `ai/venv` from another computer.
  - The assistant is written in Python (`ai/`). Laravel starts it for each question and hands it only the entries this user may see. It finds names, dates and the kind of question, also with typing mistakes, works the answer out with SQL and says it in the language of the question. It knows about 30 kinds of questions: totals, rankings, comparisons, shares, averages, trends, stock on any day, prices, who got nothing, single entries, unusual entries, what to order, how to use the system.
  - It suggests where goods could be given next ("Where can we donate next month?"): places that usually get goods at that time, places that have waited for more than a year, places never served, and fitting goods in stock. This comes only from earlier entries.
  - It explains every part of Sevarth ("What is a VR number?", "Tell me about reports") with the present figures, and gives practical advice on donation work: storing, camps, choosing people, quality, winter, records. "Tell me more" shows the steps.
  - All these texts are in `ai/topics.txt`, in English and Hindi. To teach it something new, copy a block there, change it and save. Nothing else is needed.
  - It answers greetings, small talk, today's date and small sums. Really free talk needs the language model below; such answers are marked as not from the register.
  - "Is there any mismatch in the data?" checks the register (`ai/sevarth/check.py`): days on which more was given than was in stock, received minus given against the stock, entries that look entered twice, gate pass numbers used twice, dates in the future, unusually large quantities and what is not filled in. Also for one item, place or year. "Where is the issue in the imported sheet?" names the tab and row in the Excel file (`ai/sevarth/sheet.py`), and where the tab SUMMARY does not agree with the other tabs.
  - "Minimum and maximum stock for each month", "forecast of saris for the next 6 months", "how many coats will we need in november" are worked out month by month for each item (`ai/sevarth/plan.py`). Least = the most given in that month in the last three years, or half of a stronger month beside it; most = the least plus the usual need of the month after. Every answer tells how the rule would have done in the last 24 months.
  - Questions about the time to come are recognised and answered in `ai/sevarth/ahead.py`: is the stock enough, can we give 500, when is it finished, what to buy and what it costs, budget, what if 20% more, which place, how many gate passes, what is left in March, busiest month, what not to buy, how many people, how sure it is. The answer comes first, in plain words, and buttons offer the next questions. "How do you calculate min and max?" shows the calculation step by step with the real figures of one item. They are estimates from the same months of up to three earlier years.
  - "Who am I", "what can I do here", "my last entries", "who is the admin", "what is new today", "which version is this", "how many days until Diwali" are answered in `ai/sevarth/person.py` from what Laravel tells about the signed-in person. A question that is not understood gets the nearest questions as buttons (`ai/sevarth/offer.py`, list in `ai/ask.txt`); each is tried first, so that no button leads nowhere. Typing its number works too.
  - Every figure is counted, none is guessed. If it did not understand a word, the answer says so.
  - Optional: a free language model on the same computer (Ollama, about 8 GB of memory). It is asked only when a question is in unusual words. It writes a query, never a figure; the query can only read. Without a graphics card this can take a minute or more. `ai-setup.bat` offers to load it.
  - Without Python a simpler built-in assistant answers.
  - An online service with the OpenAI interface also works (address and model in Settings, `AI_KEY` in `.env`). Questions and figures then leave the building.
- Every list can be searched and filtered. Lists of entries search on the server; reports, stock and name lists search, filter by column and sort in the browser.
- **Report builder** compares several chosen items in their own colours. Rupees and pieces get a chart each. X and Y axis can be switched.
- Entries are made in this order: financial year, department, items, date, quantity.
- **No approval step**: goods sent and stock counts change the stock as soon as they are saved. **Settings > Approval** switches the step with a second person on again.
- Goods received, goods sent and stock counts can have an earlier date, except in a closed year. Goods sent need enough stock on that day and for all later entries.
- **Correct this entry** changes date, party, items and quantities of any saved entry, also of an earlier year. The stock of every later day follows. It needs the permission to cancel goods received or to approve goods sent. A closed year stays as it is.
- **Stock** shows opening, received, issued and closing stock of a financial year. **Reports > Year-wise stock** shows all years. The closing stock of one year is always the opening stock of the next; nothing is carried over by hand.
- **Item prices** have a first and a last date. Reports use the price of each entry's own date, so an old price that is corrected shows everywhere.
- **Administration > Change log** shows who changed items, entries and settings. Price changes have their own log.
- Goods sent show who issued them and who reviewed them. Every report can run from one date to another.
- The box at the top finds a VR number, gate pass, bill or item. **Help** opens the guide in the language on the screen; its texts are in `resources/help`.
- **Reports > Excel sheet report** shows the old workbook tab by tab and downloads all its sheets in one Excel file.
- An entry with items of two departments is visible to both, but only someone with both departments (or the admin) can change, approve, dispatch or cancel it.
- The update to 3.2 moves items, entries, people and saved reports to these departments once. Goods the sheet does not know keep their department unless their category is one of the tabs.
- After an update from version 1, only the admin has departments. Everyone else sees no goods until the admin chooses their departments under **Users**.
- A destination, person, supplier, vehicle, driver or category used by another department can only be changed by someone who sees every department.
- Stock is kept once per item. Departments decide who sees it; they are not separate stores.

## Reports

**Reports > Report builder** has 12 ready-made reports. You can also choose rows, columns, figures, filters and a chart, then save the report. Each one exports to Excel and PDF.

## Import and export

- **Export in the layout of your Excel sheet** writes the same 13 tabs, headings and columns as the old workbook, filled up to today.

- Every list and report has **Excel** and **PDF** buttons. **Export all data** puts everything in one Excel file.
- Import takes `.xls`, `.xlsx` and `.csv`. Download an empty sheet, fill it and read it in. Hindi and English headings and names both work.
- Nothing is saved until you check the rows and confirm. One wrong entry stops the whole import, so half an import is never saved.

## Backup

- A backup is made by itself on each day the system is used, and kept for 30 days in `storage\app\backups`.
- With a second folder in Settings, each backup is copied there too. Copy one to USB every week.
- `backup.bat` makes one now. To restore, drag a backup file onto `restore.bat`. It saves the present data first.

## Update

With Git, in the folder of the system: `git pull`, then `php deploy/setup.php`. Setup makes a backup first, updates the database and keeps your data.

Without Git:

1. Make a backup.
2. Copy the new files over the old folder and choose **Replace**. Keep `.env`, `storage` and `vendor`.
3. Run `setup.bat`, or `php deploy/setup.php` in the folder. It updates the database and keeps your data.

## For developers

- The stock ledger is written only in `app/Services/StockService.php`. Rows are never edited or deleted.
- Texts are in `lang/hi.json`; the English text is the key.
- The `vendor` folder here has no test tools. With internet, `composer install` adds them; then run `vendor/bin/phpunit`.
  Set `OLD_WORKBOOK` to the path of the old Excel file to include the full import test.
- The assistant: `ai/main.py` (one question in, one answer out), `ai/sevarth/words.py` (words and their other spellings), `think.py` (question to plan), `answer.py` (plan to SQL and sentence), `examples.txt` (examples it learns from). Data and rights come from `app/Services/Chat/Dataset.php`. Tests: `ai/venv/Scripts/python -m unittest discover -s ai/tests`. Did it get a question wrong? Add it to `ai/tests/questions.txt` with the right answer, then teach it the word.
- Font: Mukta by Ek Type, SIL Open Font License (`resources/fonts/OFL.txt`).
