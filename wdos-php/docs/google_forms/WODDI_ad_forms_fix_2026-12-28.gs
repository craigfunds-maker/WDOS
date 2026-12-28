// WODDI Facebook ad forms: Azeez's corrections of 28 Dec 2026, for all four forms (WGMN and WNNN, leadership and membership).
// Run fixAdForms once as woddi.org@gmail.com. It edits the forms in place, so their links, the Facebook ads and the responses
// already received stay the same. Running it again changes nothing more. The new question titles match WDOS v109.137.
var FORMS = {
  WGMN_LEAD:   { net: 'WGMN', kind: 'leadership', title: 'WGMN Leadership: Lead Where You Live',
                 url: 'https://docs.google.com/forms/d/e/1FAIpQLSeqa4RTc64_gNJ9Rj6Rw6gTQ6F_yir7ifkzkGeEumyEWV5OVQ/viewform' },
  WGMN_MEMBER: { net: 'WGMN', kind: 'membership', title: 'WGMN Membership: No Woman Is Left Out',
                 url: 'https://docs.google.com/forms/d/e/1FAIpQLSeEntFOpqrk6YZuDn8dqfT6T74iAQSMClT8fQ_Wh8wCQ1GFGA/viewform' },
  WNNN_LEAD:   { net: 'WNNN', kind: 'leadership', title: 'WNNN Leadership: Your Leadership Starts Here',
                 url: 'https://docs.google.com/forms/d/e/1FAIpQLSeyx4gRYaglSoRNBg6itRJ_t2ixCMpS2XLnua6XboArlXfIaA/viewform' },
  WNNN_MEMBER: { net: 'WNNN', kind: 'membership', title: 'WNNN Membership: Becoming More, Becoming Ready',
                 url: 'https://docs.google.com/forms/d/e/1FAIpQLSebilwt7VV8j95bQdWB_f0BKRvePrMEOL3RPpjh_7qwz7NcQw/viewform' }
};
// Positions in full, as each network names them. WNNN Africa says Country Lead, the WNNN diaspora says Country Representative (decision D01 is open), so both are named.
var LEVELS = {
  WGMN: [
    'Country Representative or Deputy Country Representative',
    'State or Regional Coordinator, or Assistant State or Regional Coordinator',
    'LGA or District Coordinator, or Assistant LGA or District Coordinator',
    'Community Cluster (Ward) Coordinator, or Assistant Community Cluster Coordinator',
    'Chapter Coordinator or Assistant Chapter Coordinator',
    'I am not sure. Place me where WGMN needs a volunteer leader'
  ],
  WNNN: [
    'Country Lead or Deputy Country Lead (Country Representative or Deputy Country Representative in the diaspora)',
    'State or Regional Lead, or Assistant State or Regional Lead',
    'LGA or District Lead, or Assistant LGA or District Lead',
    'Community Cluster (Ward) Lead, or Assistant Community Cluster Lead',
    'Chapter Lead or Assistant Chapter Lead',
    'I am not sure. Place me where WNNN needs a volunteer leader'
  ]
};
var AGE = {
  WGMN: 'WGMN (WODDI Good Mother Network) is for women aged 30 and above. WNNN (WODDI Nurture Next-Gen Network) is for young women aged 18 to 29.',
  WNNN: 'WNNN (WODDI Nurture Next-Gen Network) is for young women aged 18 to 29. WGMN (WODDI Good Mother Network) is for women aged 30 and above.'
};

function findForm(title) {
  var it = DriveApp.searchFiles("mimeType='application/vnd.google-apps.form' and title='" + title.replace(/'/g, "\\'") + "' and trashed=false");
  var out = []; while (it.hasNext()) out.push(it.next());
  if (out.length !== 1) throw new Error('Expected one form called "' + title + '", found ' + out.length + '.');
  return FormApp.openById(out[0].getId());
}

function fixAdForms() {
  Object.keys(FORMS).forEach(function (key) {
    var f = FORMS[key], form = findForm(f.title), done = [];
    if (form.getPublishedUrl().indexOf(f.url.split('/d/e/')[1].split('/')[0]) < 0) throw new Error(f.title + ': this is not the form in the Facebook ad. Nothing changed.');
    var other = f.net === 'WGMN' ? 'WNNN' : 'WGMN';
    var find = function (t) { var it = form.getItems(); for (var i = 0; i < it.length; i++) if (it[i].getTitle() === t) return it[i]; return null; };

    // 1. WDOS spelled out the first time the form names it
    var d = form.getDescription();
    if (d.indexOf('WODDI Digital Operating System') < 0) { form.setDescription(d.replace('WDOS', 'WODDI Digital Operating System (WDOS)')); done.push('WDOS spelled out'); }

    // 2. the age rule for this network, with the other network's two forms for anyone outside it
    var age = find('Your age group');
    if (age) {
      var txt = AGE[f.net] + ' If you are ' + (f.net === 'WGMN' ? '18 to 29' : '30 or above') + ', please use the ' + other + ' forms instead. '
        + other + ' Leadership: ' + FORMS[other + '_LEAD'].url + ' . ' + other + ' Membership: ' + FORMS[other + '_MEMBER'].url;
      if (age.getHelpText() !== txt) { age.setHelpText(txt); done.push('age rule and ' + other + ' links'); }
    }

    // 3. sex, straight after the surname
    if (!find('Sex')) {
      var sex = form.addMultipleChoiceItem().setTitle('Sex').setChoiceValues(['Female', 'Male']).setRequired(true);
      var last = find('Last name (surname)'); if (last) form.moveItem(sex.getIndex(), last.getIndex() + 1);
      done.push('Sex added');
    }

    // 4. the phone question without the example number
    var ph = find('Phone number (WhatsApp if you have it), with country code');
    if (ph && ph.getHelpText() !== '') {
      ph.asTextItem().setHelpText('').setValidation(FormApp.createTextValidation().requireTextMatchesPattern('^\\+?[0-9 ()-]{7,20}$')
        .setHelpText('Write the number with the country code.').build());
      done.push('phone example removed');
    }

    // 5. where she lives
    var c = find('Country where you live'); if (c) { c.setTitle('Country of residence'); done.push('Country of residence'); }
    var w = find('Community, town or ward'); if (w) { w.setTitle('Community cluster (ward or its equivalent in other countries)'); done.push('Community cluster'); }

    if (f.kind === 'leadership') {
      // 6. the positions of this network in full
      var lv = find('Leadership level you are applying for');
      if (lv) {
        var now = lv.asMultipleChoiceItem().getChoices().map(function (x) { return x.getValue(); });
        if (now.join('|') !== LEVELS[f.net].join('|')) { lv.asMultipleChoiceItem().setChoiceValues(LEVELS[f.net]); done.push(f.net + ' positions in full'); }
      }
      var pl = find('The place you would lead'); if (pl) { form.deleteItem(pl); done.push('removed: The place you would lead'); }
      var lg = find('Languages you speak');
      if (lg && lg.getHelpText() !== 'For example: English, French, Swahili, Portuguese, Arabic') { lg.setHelpText('For example: English, French, Swahili, Portuguese, Arabic'); done.push('languages example'); }
    } else {
      // 7. membership: WDOS places every new member in a chapter near her, so the chapter questions go
      ['Are you already in a WODDI chapter?', 'Name or place of your chapter'].forEach(function (t) { var x = find(t); if (x) { form.deleteItem(x); done.push('removed: ' + t); } });
    }

    // 8. the referral question, worded professionally
    var rf = find('Who referred you? (name or WODDI referral code)');
    if (rf) {
      rf.setTitle('Referred by (name or WODDI referral code)')
        .setHelpText('Optional. If a WODDI leader, member or envoy introduced you to WODDI, please write their full name or WODDI referral code.');
      done.push('referral reworded');
    }
    Logger.log(f.title + ': ' + (done.length ? done.join('; ') : 'nothing left to change'));
  });
}

// Read-only check: lists every question of the four forms, to confirm the corrections.
function listAdForms() {
  Object.keys(FORMS).forEach(function (key) {
    var form = findForm(FORMS[key].title);
    Logger.log('== ' + form.getTitle());
    form.getItems().forEach(function (it) { Logger.log(it.getIndex() + '. ' + it.getTitle() + (it.getHelpText() ? '  [' + it.getHelpText() + ']' : '')); });
  });
}
