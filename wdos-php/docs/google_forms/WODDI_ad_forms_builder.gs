/**
 * WODDI global expansion: the four Facebook ad forms (WGMN Leadership, WGMN Membership, WNNN Leadership, WNNN Membership).
 * Run createWoddiAdForms once, from woddi.org@gmail.com. It makes the four forms, one response spreadsheet (a tab per form) and an
 * Index tab with each form's link. Running it again does nothing (it remembers what it made). Written by Claude for Azeez, 21 Dec 2026.
 * The question titles are what WDOS reads when HQ imports the responses: keep them as they are.
 */
var COUNTRIES = ["Afghanistan", "Albania", "Algeria", "Andorra", "Angola", "Antigua and Barbuda", "Argentina", "Armenia", "Australia", "Austria", "Azerbaijan", "Bahamas", "Bahrain", "Bangladesh", "Barbados", "Belarus", "Belgium", "Belize", "Benin", "Bhutan", "Bolivia", "Bosnia and Herzegovina", "Botswana", "Brazil", "Brunei", "Bulgaria", "Burkina Faso", "Burundi", "Cabo Verde", "Cambodia", "Cameroon", "Canada", "Central African Republic", "Chad", "Chile", "China", "Colombia", "Comoros", "Congo", "Costa Rica", "Croatia", "Cuba", "Cyprus", "Czechia", "Côte d'Ivoire", "DR Congo", "Denmark", "Djibouti", "Dominica", "Dominican Republic", "Ecuador", "Egypt", "El Salvador", "Equatorial Guinea", "Eritrea", "Estonia", "Eswatini", "Ethiopia", "Fiji", "Finland", "France", "Gabon", "Gambia", "Georgia", "Germany", "Ghana", "Greece", "Grenada", "Guatemala", "Guinea", "Guinea-Bissau", "Guyana", "Haiti", "Honduras", "Hungary", "Iceland", "India", "Indonesia", "Iran", "Iraq", "Ireland", "Israel", "Italy", "Jamaica", "Japan", "Jordan", "Kazakhstan", "Kenya", "Kiribati", "Kosovo", "Kuwait", "Kyrgyzstan", "Laos", "Latvia", "Lebanon", "Lesotho", "Liberia", "Libya", "Liechtenstein", "Lithuania", "Luxembourg", "Madagascar", "Malawi", "Malaysia", "Maldives", "Mali", "Malta", "Marshall Islands", "Mauritania", "Mauritius", "Mexico", "Micronesia", "Moldova", "Monaco", "Mongolia", "Montenegro", "Morocco", "Mozambique", "Myanmar", "Namibia", "Nauru", "Nepal", "Netherlands", "New Zealand", "Nicaragua", "Niger", "Nigeria", "North Korea", "North Macedonia", "Norway", "Oman", "Pakistan", "Palau", "Palestine", "Panama", "Papua New Guinea", "Paraguay", "Peru", "Philippines", "Poland", "Portugal", "Qatar", "Romania", "Russia", "Rwanda", "Saint Kitts and Nevis", "Saint Lucia", "Saint Vincent and the Grenadines", "Samoa", "San Marino", "Saudi Arabia", "Senegal", "Serbia", "Seychelles", "Sierra Leone", "Singapore", "Slovakia", "Slovenia", "Solomon Islands", "Somalia", "South Africa", "South Korea", "South Sudan", "Spain", "Sri Lanka", "Sudan", "Suriname", "Sweden", "Switzerland", "Syria", "São Tomé and Príncipe", "Taiwan", "Tajikistan", "Tanzania", "Thailand", "Timor-Leste", "Togo", "Tonga", "Trinidad and Tobago", "Tunisia", "Turkmenistan", "Tuvalu", "Türkiye", "Uganda", "Ukraine", "United Arab Emirates", "United Kingdom", "United States", "Uruguay", "Uzbekistan", "Vanuatu", "Vatican City", "Venezuela", "Vietnam", "Yemen", "Zambia", "Zimbabwe"];
var PRIVACY = 'https://woddicrm.org/privacy';
var LANGS = ['Arabic', 'English', 'French', 'Portuguese', 'Swahili'];

var FORMS = [
  { key: 'WGMN_LEAD', net: 'WGMN', kind: 'leadership', title: 'WGMN Leadership: Lead Where You Live',
    intro: 'WODDI Good Mother Network (WGMN) volunteer leadership, for women aged 30 and above.\nHelp build a community that supports women and families, in your country, state, district, community or chapter.\n\nIt takes about 5 minutes. WODDI uses your answers to create your WDOS account invitation, so you will not type them twice.' },
  { key: 'WGMN_MEMBER', net: 'WGMN', kind: 'membership', title: 'WGMN Membership: No Woman Is Left Out',
    intro: 'WODDI Good Mother Network (WGMN) membership, for women aged 30 and above.\nJoin a network committed to learning, connection, service and community wellbeing.\n\nIt takes about 3 minutes. WODDI uses your answers to create your WDOS account invitation and place you in a chapter near you.' },
  { key: 'WNNN_LEAD', net: 'WNNN', kind: 'leadership', title: 'WNNN Leadership: Your Leadership Starts Here',
    intro: 'WODDI Nurture Next-Gen Network (WNNN) volunteer leadership, for young women aged 18 to 29.\nBring your ideas, initiative and commitment to service, and help nurture the next generation of women leaders.\n\nIt takes about 5 minutes. WODDI uses your answers to create your WDOS account invitation, so you will not type them twice.' },
  { key: 'WNNN_MEMBER', net: 'WNNN', kind: 'membership', title: 'WNNN Membership: Becoming More, Becoming Ready',
    intro: 'WODDI Nurture Next-Gen Network (WNNN) membership, for young women aged 18 to 29.\nConnect, learn, develop your leadership and contribute to your community.\n\nIt takes about 3 minutes. WODDI uses your answers to create your WDOS account invitation and place you in a chapter near you.' }
];

function createWoddiAdForms() {
  var props = PropertiesService.getScriptProperties();
  if (props.getProperty('made')) { Logger.log('Already made. Index: ' + props.getProperty('sheetUrl')); return; }
  var folder = DriveApp.createFolder('WODDI Global Expansion Ad Forms (Dec 2026)');
  var ss = SpreadsheetApp.create('WODDI Global Expansion: ad form responses');
  DriveApp.getFileById(ss.getId()).moveTo(folder);
  var made = {};
  FORMS.forEach(function (f) { made[f.key] = buildForm(f, ss, folder); });
  // the ineligible pages point to the other network's form of the same kind, so they are added once all four exist
  FORMS.forEach(function (f) {
    var other = made[(f.net === 'WGMN' ? 'WNNN_' : 'WGMN_') + (f.kind === 'leadership' ? 'LEAD' : 'MEMBER')];
    finishEligibility(made[f.key], f, other.url);
  });
  SpreadsheetApp.flush();
  ss.getSheets().forEach(function (sh) { var u = sh.getFormUrl ? sh.getFormUrl() : null; if (!u) return;      // name each response tab after its form
    FORMS.forEach(function (f) { if (u.indexOf(made[f.key].form.getId()) >= 0) sh.setName(f.key); }); });
  var idx = ss.getSheets().filter(function (sh) { return !sh.getFormUrl(); })[0] || ss.insertSheet('Index', 0); idx.setName('Index'); idx.clear();
  idx.getRange(1, 1, 1, 5).setValues([['Form', 'Network', 'Kind', 'Link to share (ads, QR code)', 'Edit link (WODDI team only)']]).setFontWeight('bold');
  var r = 2; FORMS.forEach(function (f) { var m = made[f.key]; idx.getRange(r++, 1, 1, 5).setValues([[f.title, f.net, f.kind, m.url, m.edit]]); });
  idx.getRange(r + 1, 1).setValue('Responses: one tab per form. To onboard: in WDOS, HQ > Forms received > Import Google Form responses, and upload a tab downloaded as CSV (File > Download > CSV).');
  idx.autoResizeColumns(1, 5);
  props.setProperty('made', '1'); props.setProperty('sheetUrl', ss.getUrl());
  Logger.log('Done. Index and responses: ' + ss.getUrl());
  FORMS.forEach(function (f) { Logger.log(f.title + ': ' + made[f.key].url); });
}

function buildForm(f, ss, folder) {
  var form = FormApp.create(f.title);
  DriveApp.getFileById(form.getId()).moveTo(folder);
  form.setDescription(f.intro + '\n\nPrivacy: WODDI uses these details only to contact you about this ' + (f.kind === 'leadership' ? 'leadership interest' : 'membership') + ' and to set up your WDOS account. Read how WODDI protects your data: ' + PRIVACY)
      .setProgressBar(true).setAllowResponseEdits(false).setShowLinkToRespondAgain(false).setCollectEmail(false)
      .setConfirmationMessage(f.kind === 'leadership'
        ? 'Thank you. Your application has arrived. WODDI will review it and email you a link to complete your WDOS account, with your details already filled in. Watch your email and WhatsApp. No Woman Is Left Out.'
        : 'Thank you. Your registration has arrived. WODDI will email you a link to complete your WDOS account, with your details already filled in, and place you in a chapter near you. No Woman Is Left Out.');
  form.setDestination(FormApp.DestinationType.SPREADSHEET, ss.getId());

  // 1. eligibility first, so nothing personal is asked of someone who cannot join this network
  var elig = form.addMultipleChoiceItem().setTitle('Your age group').setRequired(true)
      .setHelpText(f.net === 'WGMN' ? 'WGMN is for women aged 30 and above. WNNN is for young women aged 18 to 29.' : 'WNNN is for young women aged 18 to 29. WGMN is for women aged 30 and above.');

  // 2. about you: what WDOS sign-up needs
  var about = form.addPageBreakItem().setTitle('About you').setHelpText('As on your identity documents. WDOS uses these to set up your account.');
  form.addTextItem().setTitle('First name').setRequired(true);
  form.addTextItem().setTitle('Last name (surname)').setRequired(true);
  form.addDateItem().setTitle('Date of birth').setRequired(true).setHelpText('WDOS uses it to confirm your network (WGMN 30 and above, WNNN 18 to 29) and to wish you a happy birthday.');
  form.addTextItem().setTitle('Email address').setRequired(true).setHelpText('WODDI sends your WDOS account link here.')
      .setValidation(FormApp.createTextValidation().requireTextIsEmail().setHelpText('Write a valid email address.').build());
  form.addTextItem().setTitle('Phone number (WhatsApp if you have it), with country code').setRequired(true).setHelpText('For example +234 803 000 0000')
      .setValidation(FormApp.createTextValidation().requireTextMatchesPattern('^\\+?[0-9 ()-]{7,20}$').setHelpText('Write the number with the country code, for example +234 803 000 0000.').build());
  form.addMultipleChoiceItem().setTitle('Preferred language').setChoiceValues(LANGS).setRequired(true);

  // 3. where you live: WDOS's country, region, district and community (chapter placement)
  form.addPageBreakItem().setTitle('Where you live').setHelpText('WDOS places you in your country, state or region, district and community, and in a chapter near you.');
  form.addListItem().setTitle('Country where you live').setChoiceValues(COUNTRIES).setRequired(true);
  form.addTextItem().setTitle('State, region or province').setRequired(true);
  form.addTextItem().setTitle('LGA, district or city').setRequired(true);
  form.addTextItem().setTitle('Community, town or ward').setRequired(true);

  // 4. what the network needs to know
  if (f.kind === 'leadership') {
    form.addPageBreakItem().setTitle('Your leadership').setHelpText('Volunteer roles. Selection follows screening.');
    form.addMultipleChoiceItem().setTitle('Leadership level you are applying for').setRequired(true).setChoiceValues([
      'Country (Country Coordinator or Lead, and Deputy)', 'State or region', 'LGA or district', 'Community cluster or ward', 'Chapter', 'I am not sure, place me where I am needed']);
    form.addTextItem().setTitle('The place you would lead').setRequired(false).setHelpText('Only if it is not where you live, for example another state or district.');
    form.addParagraphTextItem().setTitle('Why do you want to serve as a volunteer leader?').setRequired(true);
    form.addParagraphTextItem().setTitle('Your leadership, community or volunteer experience').setRequired(true);
    form.addMultipleChoiceItem().setTitle('Hours you can give each week').setRequired(true).setChoiceValues(['1 to 2 hours', '3 to 5 hours', '6 to 10 hours', 'More than 10 hours']);
    form.addTextItem().setTitle('Languages you speak').setRequired(true).setHelpText('For example: English, Hausa');
    form.addMultipleChoiceItem().setTitle('Have you led a group, association or project before?').setRequired(true).setChoiceValues(['Yes', 'No']);
  } else {
    form.addPageBreakItem().setTitle('Your membership');
    form.addMultipleChoiceItem().setTitle('Are you already in a WODDI chapter?').setRequired(true).setChoiceValues(['Yes', 'No, please place me in a chapter near me', 'I am not sure']);
    form.addTextItem().setTitle('Name or place of your chapter').setRequired(false).setHelpText('Only if you are already in a chapter.');
    form.addCheckboxItem().setTitle('What interests you most?').setRequired(false).setChoiceValues(['Learning and skills', 'Connection with other women', 'Service to my community', 'Community wellbeing', 'Growing as a leader']);
    form.addMultipleChoiceItem().setTitle('Would you also like to serve as a volunteer leader later?').setRequired(true).setChoiceValues(['Yes', 'Maybe', 'Not now']);
  }

  // 5. how she found us and her agreement
  form.addPageBreakItem().setTitle('Last step');
  form.addListItem().setTitle('How did you hear about WODDI?').setRequired(true).setChoiceValues(['Facebook ad', 'Instagram', 'WhatsApp', 'A WODDI leader or member', 'A friend or family member', 'Church, mosque or association', 'WODDI website', 'Other']);
  form.addTextItem().setTitle('Who referred you? (name or WODDI referral code)').setRequired(false).setHelpText('Leave empty if nobody referred you.');
  form.addCheckboxItem().setTitle('Your agreement').setRequired(true).setChoiceValues([
    'I agree that WODDI may contact me by email, phone or WhatsApp about this ' + (f.kind === 'leadership' ? 'application' : 'membership') + ', and create my WDOS account invitation from these details.',
    'I have read the WODDI privacy notice (' + PRIVACY + ').'
  ]).setValidation(FormApp.createCheckboxValidation().requireSelectAtLeast(2).setHelpText('Please tick both boxes to continue.').build());
  return { form: form, elig: elig, about: about, url: form.getPublishedUrl(), edit: form.getEditUrl() };
}

function finishEligibility(m, f, otherUrl) {
  var form = m.form;
  var wrong = form.addPageBreakItem().setTitle(f.net === 'WGMN' ? 'WNNN is the network for you' : 'WGMN is the network for you')
      .setHelpText((f.net === 'WGMN' ? 'You are between 18 and 29, so the WODDI Nurture Next-Gen Network (WNNN) is for you. ' : 'You are 30 or above, so the WODDI Good Mother Network (WGMN) is for you. ')
        + 'Please use this form instead: ' + otherUrl + '\n\nSubmit this page to close, then open the link.');
  wrong.setGoToPage(FormApp.PageNavigationType.SUBMIT);      // reaching this page from the last step means the form is finished
  var young = form.addPageBreakItem().setTitle('Thank you for your interest')
      .setHelpText("WODDI's networks are for women aged 18 and above, so we cannot take your details. A parent, guardian or teacher can contact WODDI at woddingo@gmail.com about programmes for girls.\n\nSubmit this page to close.");
  young.setGoToPage(FormApp.PageNavigationType.SUBMIT);
  var e = m.elig;
  e.setChoices(f.net === 'WGMN'
    ? [e.createChoice('30 years or above', m.about), e.createChoice('18 to 29 years', wrong), e.createChoice('Under 18', young)]
    : [e.createChoice('18 to 29 years', m.about), e.createChoice('30 years or above', wrong), e.createChoice('Under 18', young)]);
}
