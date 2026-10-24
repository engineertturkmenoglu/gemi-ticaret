<?php

declare(strict_types=1);

/*
 * "About this screen": a short guide above every screen saying what it shows, where its figures
 * come from and what can be done there. The key is the screen's route name.
 */
return [
    'title' => 'About this screen',
    'more' => 'Details',
    'less' => 'Hide',
    'shows' => 'What is here',
    'source' => 'Where the figures come from',
    'actions' => 'What you can do',

    'form' => [
        'summary' => 'A record form: fill in the fields and save. Fields marked optional may be left empty.',
        'shows' => 'Every field of the record; drop-down lists can be searched.',
        'source' => 'Money is kept as exact decimals, quantities in base units and times in UTC; they are displayed according to the company settings.',
        'actions' => 'Save or cancel. Every change to a record is written to the audit log.',
    ],

    'live' => [
        'show' => [
            'summary' => 'A live summary of everything under way: which ship is where, under which contracts, how much is done and what is happening.',
            'shows' => 'A fleet map; for each operation under way its route, lifecycle, discharge progress ring, last-24-hour rate, laytime and demurrage, linked contracts, latest SOF events, trucks, exceptions and the ship\'s last position; then what is coming up and what finished in the last 30 days.',
            'source' => 'Every figure is read from the services the operation screen uses (progress, laytime, attention). Positions are third-party AIS data. Money is shown only to readers with finance rights.',
            'actions' => 'Click a ship or a card to open the operation. While open, the page refreshes itself every 2 minutes.',
        ],
    ],

    'dashboard' => [
        'summary' => 'The company at a glance: what finished in the chosen period, what is under way, how much cargo reached the site and what needs your attention now.',
        'shows' => 'Operations finished and under way, cargo delivered and truck trips, a comparison with the same period before, twelve months drawn, and open exceptions, claims, time bars and invoices awaiting a decision.',
        'source' => 'Each figure is read from the module that owns it: deliveries from weighbridge records, claims from case files, money from invoices and costs. Money is shown only to users with finance rights.',
        'actions' => 'Change the period (month, quarter, year, last 12 months); click a figure to open the list behind it.',
    ],
    'executive' => [
        'show' => [
            'summary' => 'The whole portfolio on one screen for management: what is under way, the open risks and where money is waiting.',
            'shows' => 'Operations under way and cargo in progress, open exceptions by severity, claims and their deadlines, demurrage running, invoices awaiting a decision and the result of finished operations. Below, the AI reading of these figures.',
            'source' => 'Figures come from the operation, reconciliation, laytime, claims and finance services; AI only interprets them and never calculates. Every statement in the reading cites an id from the fact list below.',
            'actions' => 'Click an item to open its operation or claim; refresh the reading when AI is switched on.',
        ],
    ],
    'operations' => [
        'index' => [
            'summary' => 'Every vessel operation of the company, with the ones needing attention first.',
            'shows' => 'Reference, vessel, cargo, route, status, progress and open exceptions of each operation. Operations missing information (vessel, ETA, agent) or carrying open risk are flagged.',
            'source' => 'Status comes from the operation\'s recorded state machine; progress from weighbridge and statement-of-facts records.',
            'actions' => 'Filter, open a new operation, download the list with its filters as Excel/CSV.',
        ],
        'show' => [
            'summary' => 'The operation\'s command centre: where it stands, how much cargo is ashore, when it will finish and what is costing money.',
            'shows' => 'The lifecycle strip (which step, what is next), discharged quantity and rate, estimated completion, demurrage and financial exposure, the ship → truck → site chain per vessel with its map, port events, parties, contracts, documents and status history.',
            'source' => 'Progress comes from port weighbridge records, times from the statement of facts, exposure from reconciliation and laytime. Every figure carries a confidence label (Confirmed, Surveyor, Estimated…).',
            'actions' => 'Use the tabs above to move through the operation, record trips, advance the status, upload documents, add a vessel.',
        ],
        'sof' => [
            'index' => [
                'summary' => 'Statement of facts (SOF): every event from the vessel\'s arrival to her departure, in the port\'s local time.',
                'shows' => 'Separate timelines for the load and discharge port: arrival, NOR, berthing, start and end of cargo operations, stoppages (weather, breakdown, holiday) and their effect on laytime.',
                'source' => 'Entries come from the port team, from AI proposals read off a document and confirmed, or from an import. Times are entered in port time and stored in UTC.',
                'actions' => 'Add an event, correct one (a reason is required, the old value is kept), read a timeline from a document.',
            ],
        ],
        'trips' => [
            'index' => [
                'summary' => 'This operation\'s truck (or wagon, barge) trips: every load lifted at the port and delivered to the site.',
                'shows' => 'Plate, driver, carrier, the ship it was loaded from, port and destination weighbridge weights, the difference, the ticket photo check and the trip status.',
                'source' => 'Weights come from weighbridge tickets (captured on a phone, by hand or by spreadsheet import); photo location and time are checked automatically.',
                'actions' => 'Record a trip, open the offline field screen, import Excel/CSV, download the list.',
            ],
            'capture' => [
                'summary' => 'Quick capture of a single trip: load and arrival weighings, plate and ticket photo.',
                'shows' => 'Vehicle, driver, vessel, weighbridge gross/tare/net and ticket number fields.',
                'source' => 'The values you enter are the weighbridge ticket itself; an uploaded photo has its location and capture time checked.',
                'actions' => 'Save the trip; suspicious records on the same plate or ticket are flagged as exceptions.',
            ],
            'offline' => [
                'summary' => 'The phone screen that works without a connection on site; records wait on the device and are sent when the connection returns.',
                'shows' => 'Load and arrival forms, records waiting on the device and the sync status.',
                'source' => 'Records are kept on the device; the system processes a record once even if it is sent twice.',
                'actions' => 'Record trips offline, sync when back online.',
            ],
            'imports' => [
                'create' => [
                    'summary' => 'Bulk import of trips from an Excel or CSV file.',
                    'shows' => 'Earlier imports, their row counts and error reports; the upload form for a new file.',
                    'source' => 'A file goes through column mapping and validation first, then is processed on the queue after a preview. The same row is never imported twice.',
                    'actions' => 'Upload a file, map its columns, download the errors, confirm the import.',
                ],
            ],
        ],
        'quantities' => [
            'index' => [
                'summary' => 'The vessel\'s quantity evidence: bill of lading, draft surveys, ship\'s figures and moisture.',
                'shows' => 'For each ship at the load and discharge port: the bill of lading (BL) quantity, the independent surveyor\'s draft survey results, ship\'s figures and moisture; plus the port\'s daily discharge reports (agent, stevedore, surveyor, terminal, master) and the operation\'s inland logistics model.',
                'source' => 'Entered from survey reports and the bill of lading; a correction supersedes the earlier record rather than deleting it. When discharge reports exist, the discharge progress, rate and estimated completion are calculated from them — even when the buyer collects with their own trucks.',
                'actions' => 'Record a measurement, correct one, link its source document.',
            ],
        ],
        'anomalies' => [
            'index' => [
                'summary' => 'The exceptions the system caught on this operation.',
                'shows' => 'Shortage beyond tolerance, stuck trips, unregistered plates, a ticket or photo used twice, over capacity, deadfreight — with severity and status.',
                'source' => 'The rules run over trip, weighbridge and photo records hourly and on every new record.',
                'actions' => 'Review an exception, close it with a reason, or turn it into a claim in one click.',
            ],
        ],
        'reconciliation' => [
            'show' => [
                'summary' => 'Quantity reconciliation: the answer to "where did the cargo go, and does it add up?"',
                'shows' => 'The three-way comparison bill of lading ≈ draft survey ≈ weighbridge total, moisture-corrected (dry tonne) figures, the tolerance limit, per-trip differences and what they are worth.',
                'source' => 'The calculation runs deterministically over the recorded measurements; every run is stored with its inputs so the same result can be reproduced later.',
                'actions' => 'Run and save the reconciliation, drill into the measurement behind a difference, open a claim from it.',
            ],
        ],
        'laytime' => [
            'show' => [
                'summary' => 'Laytime and demurrage: did the vessel stay longer than the contract allows, and what does it cost?',
                'shows' => 'Time counted and excepted (weekends, holidays, weather), laytime remaining, demurrage or despatch amount, manual overrides and the calculation history.',
                'source' => 'Rules come from the contract (discharge rate, SHINC/SHEX, notice time), events from the statement of facts. Overrides stay visible with reason, user and old/new value.',
                'actions' => 'Recalculate, override, open a demurrage claim from the calculation.',
            ],
        ],
        'costs' => [
            'index' => [
                'summary' => 'Every cost of the operation, each in its own currency.',
                'shows' => 'Freight, port, haulage, survey, demurrage and other lines; their rate, its source and date; the amount expected from the carrier\'s tariff.',
                'source' => 'Costs are entered by hand or derived automatically from laytime, claims and approved invoices.',
                'actions' => 'Add a cost, set its rate, open the source of a derived line.',
            ],
        ],
        'pnl' => [
            'summary' => 'The operation\'s result (P&L): what it made and what it lost.',
            'shows' => 'Revenue from sales invoices, cargo cost from the purchase contract, other costs, the FX gain/loss line and currency exposure. Lines without a rate are not counted as zero; they are listed separately.',
            'source' => 'Every line is kept in its own currency and converted to the reporting currency at the stored rate of its date.',
            'actions' => 'Change the report date, fill in missing rates, open the source of a line.',
        ],
        'explanation' => [
            'summary' => '"Explain this operation": a plain-language AI reading of the figures.',
            'shows' => 'The fact list — progress, quantities, reconciliation, laytime, exceptions, claims and result — and a reading that cites those facts.',
            'source' => 'AI only reads these facts and never calculates; an answer that cites nothing is refused. When a figure changes the reading is marked stale.',
            'actions' => 'Create or refresh the reading (when AI is switched on in settings).',
        ],
    ],
    'anomalies' => [
        'index' => [
            'summary' => 'Exceptions across every operation: what to look at first.',
            'shows' => 'Type, severity, operation, related trip or record and status of each exception.',
            'source' => 'Exceptions are raised automatically by trip, weighbridge, photo, invoice, time-bar and sanctions checks.',
            'actions' => 'Filter by severity and status, open an exception and turn it into a claim or close it with a reason.',
        ],
    ],
    'invoices' => [
        'index' => [
            'summary' => 'Invoices we issue and receive, the ones awaiting a decision first.',
            'shows' => 'Sales and purchase invoices, provisional or final, amount and currency, status; those deviating from the expected amount are flagged.',
            'source' => 'Sales invoices are generated from the contract price and reconciled quantity; haulage invoices are compared with the amount expected from the tariff.',
            'actions' => 'Open, review, approve or reject an invoice.',
        ],
        'show' => [
            'summary' => 'One invoice\'s lines and its comparison with the expected amount.',
            'shows' => 'Lines, taxes, rate and its source; for haulage invoices the expected and billed amount per category and the difference in per cent.',
            'source' => 'The expected amount is calculated from the carrier\'s tariff and the trips actually run.',
            'actions' => 'Approve (with a written reason when it deviates), reject, or open an overbilling claim.',
        ],
    ],
    'cases' => [
        'index' => [
            'summary' => 'Claims and cases: getting back the money that was detected.',
            'shows' => 'Shortage, carrier loss, demurrage and overbilling files; detected, claimed, agreed and recovered amounts and time-bar dates.',
            'source' => 'Files are opened from exceptions, reconciliation differences, laytime calculations or invoices.',
            'actions' => 'Open a file, filter by status, deal first with those nearest their deadline.',
        ],
        'show' => [
            'summary' => 'The full history of one claim: evidence, correspondence, amounts and deadline.',
            'shows' => 'Counterparty, evidence pack, correspondence log, claimed → agreed → recovered amounts, required-document checklist and the time-bar countdown.',
            'source' => 'Amounts come from the record the file was opened from and the agreement/settlement figures you enter.',
            'actions' => 'Add evidence, log notes and correspondence, advance the status, draft a claim letter with AI.',
        ],
        'create' => [
            'summary' => 'Open a new claim file.',
            'shows' => 'Type, counterparty, operation, amount and description fields.',
            'source' => 'Opened from an exception or a calculation, the fields arrive filled in.',
            'actions' => 'Check the details and open the file.',
        ],
    ],
    'contracts' => [
        'index' => [
            'summary' => 'Purchase, sales and charter contracts.',
            'shows' => 'Contract number, type, counterparty, laycan, price and linked operations.',
            'source' => 'Terms are entered by hand or proposed by AI from an uploaded contract and confirmed.',
            'actions' => 'Add a contract, open it, link it to operations.',
        ],
        'show' => [
            'summary' => 'A contract\'s structured terms and its original document.',
            'shows' => 'Quantity, price and price formula, laycan, discharge rate, demurrage/despatch rates, time-bar days, linked operations and documents.',
            'source' => 'These terms feed the laytime, reconciliation and invoice calculations directly.',
            'actions' => 'Edit the terms, upload a document, read terms from it and confirm the proposals.',
        ],
    ],
    'logistics' => [
        'assets' => [
            'index' => [
                'summary' => 'Carriers\' vehicles: trucks, trailers, wagons, barges, containers.',
                'shows' => 'Plate or number, type, carrier, capacity and tare.',
                'source' => 'Entered by hand; the over-capacity and unregistered-plate checks rely on this list.',
                'actions' => 'Add or edit a vehicle.',
            ],
        ],
        'drivers' => [
            'index' => [
                'summary' => 'Drivers (they do not sign in).',
                'shows' => 'Name, carrier, telephone and the last four digits of the national ID.',
                'source' => 'The national ID is kept only as a keyed hash (GDPR/KVKK).',
                'actions' => 'Add or edit a driver, or anonymise their personal data.',
            ],
        ],
        'carrier-rates' => [
            'index' => [
                'summary' => 'Carrier tariffs: unit prices by route and transport mode.',
                'shows' => 'Carrier, route, mode, unit price, currency and validity dates.',
                'source' => 'These tariffs set the expected cost per trip and the invoice check.',
                'actions' => 'Add or update a tariff.',
            ],
        ],
    ],
    'counterparties' => [
        'index' => [
            'summary' => 'The companies you work with: suppliers, buyers, owners, agents, carriers, surveyors.',
            'shows' => 'Legal name, types, country, tax number and sanctions screening status.',
            'source' => 'Entered by hand; screened regularly when a sanctions list is configured.',
            'actions' => 'Add, search, download the list.',
        ],
        'show' => [
            'summary' => 'A company\'s card.',
            'shows' => 'Contact details and people, operations run together, contracts and sanctions screening results.',
            'source' => 'Screening results are kept with the version of the list used; clean results are recorded too.',
            'actions' => 'Edit the details, add a contact, clear a match with a reason.',
        ],
    ],
    'commodities' => [
        'index' => [
            'summary' => 'Cargo definitions: how you measure each product and how much loss you treat as normal.',
            'shows' => 'Product name, cargo type (dry bulk, bagged, liquid…), primary measure, moisture and quality tracking.',
            'source' => 'From the shared templates or defined for your company.',
            'actions' => 'Add a cargo definition, edit its tolerance profiles.',
        ],
        'show' => [
            'summary' => 'A cargo definition\'s measurement rules and tolerance profiles.',
            'shows' => 'Cargo type, unit, moisture/quality settings and the expected loss limits per route.',
            'source' => 'Reconciliation and exception rules use these tolerances.',
            'actions' => 'Edit the definition, add a tolerance for a route.',
        ],
    ],
    'vessels' => [
        'index' => [
            'summary' => 'The vessels you work with.',
            'shows' => 'Name, IMO, flag, type and tonnage.',
            'source' => 'Entered by hand; the IMO check digit is validated.',
            'actions' => 'Add or open a vessel.',
        ],
        'show' => [
            'summary' => 'A vessel\'s record: her voyages, performance and last position.',
            'shows' => 'Cargoes carried, discharge rates, open exceptions, laytime cost, voyage results, a map of her last known position and sanctions screening.',
            'source' => 'The position is third-party AIS data and feeds no figure; everything else is read from the operation services.',
            'actions' => 'Edit the vessel, open the related operations.',
        ],
    ],
    'ports' => [
        'index' => [
            'summary' => 'Ports and their time zones.',
            'shows' => 'UN/LOCODE, country and time zone; the shared list and your company\'s own ports.',
            'source' => 'Statement-of-facts times are read in the port\'s time zone.',
            'actions' => 'Add or open a port.',
        ],
        'show' => [
            'summary' => 'A port\'s details and the operations calling there.',
            'shows' => 'Code, country, time zone and the operations calling at the port.',
            'source' => 'From the shared port list or your company\'s definition.',
            'actions' => 'Edit your company\'s own ports.',
        ],
    ],
    'notifications' => [
        'index' => [
            'summary' => 'Notifications sent to you.',
            'shows' => 'Time-bar warnings, assignments and other notices from the system.',
            'source' => 'Raised by scheduled checks and by other users\' actions.',
            'actions' => 'Open a notification, mark it as read.',
        ],
    ],
    'search' => [
        'summary' => 'One box for everything: a plate, a reference, an invoice number, a ship or a company.',
        'shows' => 'Only records you may already open are listed.',
        'source' => 'The search is limited to your company\'s records.',
        'actions' => 'Press "/" on any screen to jump to search.',
    ],
    'ai-proposals' => [
        'show' => [
            'summary' => 'Terms read from a contract by AI, each waiting for your decision.',
            'shows' => 'Every proposed term, the sentence it was read from and the proposed value.',
            'source' => 'AI proposes, you confirm; nothing is written while any field is undecided.',
            'actions' => 'Accept, edit or reject each field, then apply.',
        ],
    ],
    'sof-proposals' => [
        'show' => [
            'summary' => 'Statement-of-facts events read from a document, each waiting for your decision.',
            'shows' => 'Proposed event type, port side, port local time and the line it was read from.',
            'source' => 'Confirmed events are added to the timeline with the confidence "AI-extracted".',
            'actions' => 'Confirm or correct the events one by one.',
        ],
    ],
    'trip-imports' => [
        'show' => [
            'summary' => 'The details of one import.',
            'shows' => 'Column mapping, validation results, preview, rows in error and the number of trips imported.',
            'source' => 'Every row of the file is fingerprinted; the same row is never imported twice.',
            'actions' => 'Correct the mapping, download the error report, confirm the import.',
        ],
    ],
    'settings' => [
        'hub' => [
            'summary' => 'Everything that is configured rather than operated, in one place.',
            'shows' => 'Company, members and roles, exchange rates, statement-of-facts event types, connections (documents by e-mail, accounting export, AI) and the audit log.',
            'source' => 'Only the settings you have rights to are shown.',
            'actions' => 'Open a settings area.',
        ],
        'company' => [
            'edit' => [
                'summary' => 'The company\'s regional settings.',
                'shows' => 'Company name, reporting currency, default time zone, language and units.',
                'source' => 'These settings decide how every screen displays; calculations always run in base units and UTC.',
                'actions' => 'Change and save the settings.',
            ],
        ],
        'members' => [
            'index' => [
                'summary' => 'The company\'s users and pending invitations.',
                'shows' => 'Members, their roles and status, and invitations sent.',
                'source' => 'Each member\'s rights come from the roles assigned.',
                'actions' => 'Invite a member, assign roles, suspend or reactivate.',
            ],
            'edit' => [
                'summary' => 'A member\'s roles and status.',
                'shows' => 'Assigned roles and membership status.',
                'source' => 'Nobody can be given more than you have yourself.',
                'actions' => 'Change roles, suspend the membership.',
            ],
        ],
        'invitations' => [
            'create' => [
                'summary' => 'Invite a new user to the company.',
                'shows' => 'E-mail and role fields.',
                'source' => 'The invitation is sent by e-mail with a signed link.',
                'actions' => 'Send the invitation.',
            ],
        ],
        'roles' => [
            'index' => [
                'summary' => 'Roles and permissions.',
                'shows' => 'System roles and the company\'s own roles, with how many users hold each.',
                'source' => 'Screens check permissions, never role names.',
                'actions' => 'Create or edit a custom role.',
            ],
            'show' => [
                'summary' => 'A role\'s permissions.',
                'shows' => 'Permissions grouped by module and the members holding the role.',
                'source' => 'System roles cannot be changed; custom roles can.',
                'actions' => 'Edit the custom role.',
            ],
        ],
        'exchange-rates' => [
            'index' => [
                'summary' => 'Exchange rates, with their source and date.',
                'shows' => 'Currency pairs, rate, source (central bank, bank, manual) and date.',
                'source' => 'Pulled daily when a rate feed is configured; can be added by hand. Without a rate nothing is converted.',
                'actions' => 'Add a rate, fetch current rates from the feed.',
            ],
        ],
        'sof-event-types' => [
            'index' => [
                'summary' => 'The event types used in the statement of facts.',
                'shows' => 'System event types and your company\'s own, each with its effect on laytime.',
                'source' => 'The laytime calculation counts or excepts time according to the event type.',
                'actions' => 'Add a company event type.',
            ],
        ],
        'ai' => [
            'index' => [
                'summary' => 'The AI connection, its budget and its usage.',
                'shows' => 'Provider status, connection test, monthly budget and spend this month, recent calls.',
                'source' => 'Every call is logged with tokens, cost and latency; a call that would exceed the budget is refused.',
                'actions' => 'Test the connection, set the budget.',
            ],
        ],
        'audit' => [
            'index' => [
                'summary' => 'The audit log: every change in the system — who, when, what.',
                'shows' => 'Event, user, record, old and new values.',
                'source' => 'Entries are hash-chained; they cannot be edited afterwards and are verified daily.',
                'actions' => 'Filter by user, record type and date.',
            ],
        ],
    ],
    'account' => [
        'profile' => [
            'summary' => 'Your own account.',
            'shows' => 'Name, e-mail, language, time zone, password and two-factor authentication.',
            'source' => 'Your time zone preference overrides the company default.',
            'actions' => 'Update your details, enable two-factor authentication.',
        ],
    ],
    'erp-exports' => [
        'index' => [
            'summary' => 'Accounting export: sending settled invoices and costs to the ERP.',
            'shows' => 'Prepared and delivered batches, the records they hold and their signatures.',
            'source' => 'Each record leaves exactly once; re-sending sends the same bytes.',
            'actions' => 'Prepare a batch, download it or post it to the endpoint.',
        ],
    ],
    'inbound-mail' => [
        'index' => [
            'summary' => 'Documents received by e-mail.',
            'shows' => 'E-mails to your company\'s own address, their attachments and which record they were filed to.',
            'source' => 'Filed automatically when the subject carries an unambiguous reference; otherwise they wait for a person.',
            'actions' => 'File waiting attachments to the right operation or case.',
        ],
    ],
    'reports' => [
        'index' => [
            'summary' => 'The analysis reports: profitability, carriers, demurrage & claims, transit loss.',
            'shows' => 'One card per report with what it reads and the questions it answers.',
            'source' => 'Every report is calculated from the records the operation screens use — P&L, weighbridge, laytime, claims — so a report can never disagree with them.',
            'actions' => 'Open a report; each one can be filtered by period and exported as CSV.',
        ],
        'profitability' => [
            'summary' => 'What the finished operations made, by commodity, buyer, route and month, and where a tonne\'s price goes.',
            'shows' => 'Result and margin per group, the sale price per tonne against each block of cost, the best and weakest voyages, a monthly result chart and every voyage behind the figures.',
            'source' => 'Each operation is read through its own result (P&L) at the rate each line was booked at; tonnes are the invoiced quantity. Lines without a rate are listed, never counted as zero.',
            'actions' => 'Change the period or commodity, open a voyage\'s result, export the voyages as CSV.',
        ],
        'carriers' => [
            'summary' => 'How each carrier performed: loss, trips beyond tolerance, stuck trips, exceptions and invoices against their tariff.',
            'shows' => 'A card per carrier with a grade (A–D), its score, transit loss, exceptions by rule and — with finance rights — billed against expected.',
            'source' => 'Weighbridge readings of the trips that left in the period, the anomaly engine\'s own findings and the invoice check against the carrier tariff. The grade rule is printed on the page.',
            'actions' => 'Change the period, open a carrier\'s card, export the scorecard as CSV.',
        ],
        'demurrage' => [
            'summary' => 'Where time in port turned into money, what caused it and how much of what we claimed came back.',
            'shows' => 'Demurrage and despatch per port call in each contract\'s direction, lost time by cause, totals by port, the claims funnel and claims against us.',
            'source' => 'The latest saved laytime calculation of each port call, statement-of-facts periods outside cargo work and the claim files opened in the period.',
            'actions' => 'Change the period, open a calculation, export the port calls as CSV.',
        ],
        'transit-loss' => [
            'summary' => 'How much cargo is lost between port and destination, and where.',
            'shows' => 'Loss rate by month, by carrier, by route and by commodity, with trips beyond tolerance.',
            'source' => 'Delivered trips with both a port and a destination weighbridge net; superseded readings are left out.',
            'actions' => 'Filter by period, commodity or carrier; export every group as CSV.',
        ],
    ],
];
