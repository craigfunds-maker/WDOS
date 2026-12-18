<?php
declare(strict_types=1);
/* Automatic messages in the member's own language. Each entry matches the English message WDOS writes and gives the
 * same message in Arabic, French, Portuguese and Swahili. {1}, {2} are the parts that change (a name, a number).
 * These are working translations and need review by native speakers before launch. A message with no entry stays in English. */
const NOTE_LANGS = ['ar', 'fr', 'pt', 'sw'];
const NOTE_TEMPLATES = [
  ['/^Happy birthday, (.+)$/u', '/^Everyone at WODDI HQ is celebrating you today\./u', [
    'ar' => ['عيد ميلاد سعيد يا {1}', 'الجميع في مقر WODDI يحتفل بك اليوم. شكراً لكل ما تقدمينه لشبكتك.'],
    'fr' => ['Joyeux anniversaire, {1}', 'Tout le siège de WODDI vous célèbre aujourd\'hui. Merci pour tout ce que vous apportez à votre réseau.'],
    'pt' => ['Feliz aniversário, {1}', 'Toda a sede da WODDI celebra consigo hoje. Obrigada por tudo o que dá à sua rede.'],
    'sw' => ['Heri ya siku ya kuzaliwa, {1}', 'Kila mtu katika Makao Makuu ya WODDI anakusherehekea leo. Asante kwa yote unayoutolea mtandao wako.']]],
  ['/^Your next WODDI step is ready$/u', '/^(.+), one short step is waiting/u', [
    'ar' => ['خطوتك التالية في WODDI جاهزة', '{1}، هناك خطوة قصيرة بانتظارك في رحلة الأيام السبعة. يمكنك قراءتها أو الاستماع إليها.'],
    'fr' => ['Votre prochaine étape WODDI est prête', '{1}, une courte étape vous attend dans votre parcours de sept jours. Vous pouvez la lire ou l\'écouter.'],
    'pt' => ['O seu próximo passo na WODDI está pronto', '{1}, um pequeno passo espera por si na sua jornada de sete dias. Pode ler ou ouvir.'],
    'sw' => ['Hatua yako inayofuata ya WODDI iko tayari', '{1}, hatua moja fupi inakusubiri katika safari yako ya siku saba. Unaweza kuisoma au kuisikiliza.']]],
  ['/^You have more time for your seven days$/u', '/^(.+), WDOS has given you (\d+) more days/u', [
    'ar' => ['لديك وقت إضافي لأيامك السبعة', '{1}، منحك WDOS تلقائياً {2} أيام إضافية. افتحي رحلتك وتابعي من حيث توقفتِ.'],
    'fr' => ['Vous avez plus de temps pour vos sept jours', '{1}, WDOS vous a donné automatiquement {2} jours de plus. Ouvrez votre parcours et reprenez là où vous vous étiez arrêtée.'],
    'pt' => ['Tem mais tempo para os seus sete dias', '{1}, o WDOS deu-lhe automaticamente mais {2} dias. Abra a sua jornada e continue de onde parou.'],
    'sw' => ['Umepewa muda zaidi kwa siku zako saba', '{1}, WDOS imekupa yenyewe siku {2} zaidi. Fungua safari yako na uendelee pale ulipoishia.']]],
  ['/^You are now an active WODDI member$/u', '/^You finished your seven days, (.+)\. Welcome\./u', [
    'ar' => ['أنتِ الآن عضوة فاعلة في WODDI', 'أكملتِ أيامك السبعة يا {1}. أهلاً بك. فرعك وشبكتك مفتوحان لك.'],
    'fr' => ['Vous êtes maintenant membre active de WODDI', 'Vous avez terminé vos sept jours, {1}. Bienvenue. Votre chapitre et votre réseau vous sont ouverts.'],
    'pt' => ['É agora um membro ativo da WODDI', 'Concluiu os seus sete dias, {1}. Bem-vinda. O seu capítulo e a sua rede estão abertos para si.'],
    'sw' => ['Sasa wewe ni mwanachama hai wa WODDI', 'Umemaliza siku zako saba, {1}. Karibu. Tawi lako na mtandao wako viko wazi kwako.']]],
  ['/^(.+) completed the seven days$/u', '/^A woman you invited is now an active member\./u', [
    'ar' => ['{1} أكملت الأيام السبعة', 'امرأة دعوتِها أصبحت الآن عضوة فاعلة. تُحتسب هذه دعوة مؤكدة.'],
    'fr' => ['{1} a terminé les sept jours', 'Une femme que vous avez invitée est maintenant membre active. Cela compte comme un parrainage vérifié.'],
    'pt' => ['{1} concluiu os sete dias', 'Uma mulher que convidou é agora membro ativo. Conta como uma indicação verificada.'],
    'sw' => ['{1} amemaliza siku saba', 'Mwanamke uliyemwalika sasa ni mwanachama hai. Hii inahesabiwa kama mwaliko uliothibitishwa.']]],
  ['/^Welcome to (WGMN|WNNN), (.+)$/u', '/^Your membership number is (\S+)\./u', [
    'ar' => ['مرحباً بك في {1} يا {2}', 'رقم عضويتك هو {1}. أضيفي صورتك وفعّلي الإشعارات لإكمال الإعداد.'],
    'fr' => ['Bienvenue à {1}, {2}', 'Votre numéro de membre est {1}. Ajoutez votre photo et activez les notifications pour terminer.'],
    'pt' => ['Bem-vinda à {1}, {2}', 'O seu número de membro é {1}. Adicione a sua fotografia e ative as notificações para concluir.'],
    'sw' => ['Karibu {1}, {2}', 'Namba yako ya uanachama ni {1}. Ongeza picha yako na uwashe arifa ili kukamilisha.']]],
  ['/^You have moved to a new chapter$/u', '/^WODDI HQ moved you to (.+)\. Your membership history is kept\./u', [
    'ar' => ['انتقلتِ إلى فرع جديد', 'نقلك مقر WODDI إلى {1}. سجل عضويتك محفوظ.'],
    'fr' => ['Vous avez changé de chapitre', 'Le siège de WODDI vous a transférée vers {1}. L\'historique de votre adhésion est conservé.'],
    'pt' => ['Mudou para um novo capítulo', 'A sede da WODDI transferiu-a para {1}. O histórico da sua adesão é mantido.'],
    'sw' => ['Umehamia tawi jipya', 'Makao Makuu ya WODDI yamekuhamishia {1}. Historia ya uanachama wako imehifadhiwa.']]],
  ['/^You have been placed in a chapter$/u', '/^Your chapter is (.+)\. Open it to meet your chapter\./u', [
    'ar' => ['تم تعيينك في فرع', 'فرعك هو {1}. افتحيه لتتعرفي على فرعك.'],
    'fr' => ['Vous avez été placée dans un chapitre', 'Votre chapitre est {1}. Ouvrez-le pour rencontrer votre chapitre.'],
    'pt' => ['Foi colocada num capítulo', 'O seu capítulo é {1}. Abra-o para conhecer o seu capítulo.'],
    'sw' => ['Umepangwa kwenye tawi', 'Tawi lako ni {1}. Lifungue ili ukutane na tawi lako.']]],
  ['/^Due today: (.+)$/u', '/^This task is due today\./u', [
    'ar' => ['مستحقة اليوم: {1}', 'هذه المهمة مستحقة اليوم.'],
    'fr' => ['À faire aujourd\'hui : {1}', 'Cette tâche est à rendre aujourd\'hui.'],
    'pt' => ['Vence hoje: {1}', 'Esta tarefa vence hoje.'],
    'sw' => ['Inatakiwa leo: {1}', 'Kazi hii inatakiwa kukamilika leo.']]],
  ['/^Add your photograph$/u', '/^(.+), your profile still has no photograph\./u', [
    'ar' => ['أضيفي صورتك', '{1}، ملفك ما زال بلا صورة. يستغرق ذلك دقيقة ويساعد قائداتك على التعرّف عليك.'],
    'fr' => ['Ajoutez votre photo', '{1}, votre profil n\'a pas encore de photo. Cela prend une minute et aide vos responsables à vous reconnaître.'],
    'pt' => ['Adicione a sua fotografia', '{1}, o seu perfil ainda não tem fotografia. Demora um minuto e ajuda as suas líderes a reconhecê-la.'],
    'sw' => ['Ongeza picha yako', '{1}, wasifu wako bado hauna picha. Inachukua dakika moja na huwasaidia viongozi wako kukutambua.']]],
  // v109.13: meeting notes lead with the meeting's own name
  ['/^(.+): approved$/u', '/^(.+)\. The Join button is ready now\.$/u', [
    'ar' => ['{1}: تمت الموافقة', '{1}. زر الانضمام جاهز الآن.'], 'fr' => ['{1} : approuvée', '{1}. Le bouton Rejoindre est prêt dès maintenant.'], 'pt' => ['{1}: aprovada', '{1}. O botão Entrar já está pronto.'], 'sw' => ['{1}: imeidhinishwa', '{1}. Kitufe cha Jiunge kiko tayari sasa.']]],
  ['/^You are invited: (.+)$/u', '/^(.*)$/u', [
    'ar' => ['أنتِ مدعوّة: {1}', '{1}'], 'fr' => ['Vous êtes invitée : {1}', '{1}'], 'pt' => ['Está convidada: {1}', '{1}'], 'sw' => ['Umealikwa: {1}', '{1}']]],
  ['/^(.+): not approved$/u', '/^(.*)$/su', [
    'ar' => ['{1}: لم تتم الموافقة', '{1}'], 'fr' => ['{1} : non approuvée', '{1}'], 'pt' => ['{1}: não aprovada', '{1}'], 'sw' => ['{1}: haijaidhinishwa', '{1}']]],
  ['/^(.+): (meeting request|cancelled)$/u', '/^(.*)$/u', [
    'ar' => ['{1}: {2}', '{1}'], 'fr' => ['{1} : {2}', '{1}'], 'pt' => ['{1}: {2}', '{1}'], 'sw' => ['{1}: {2}', '{1}']]],
  ['/^Cancelled: (.+)$/u', '/^(.*)$/su', [
    'ar' => ['أُلغي: {1}', '{1}'], 'fr' => ['Annulée : {1}', '{1}'], 'pt' => ['Cancelada: {1}', '{1}'], 'sw' => ['Umeghairiwa: {1}', '{1}']]],
  ['/^Minutes: (.+)$/u', '/^(\d+) attended\.$/u', [
    'ar' => ['محضر: {1}', 'عدد الحاضرين: {1}.'], 'fr' => ['Compte rendu : {1}', '{1} participants.'], 'pt' => ['Ata: {1}', '{1} participantes.'], 'sw' => ['Kumbukumbu: {1}', 'Waliohudhuria {1}.']]],
  ['/^Meeting flier ready: (.+)$/u', '/^Open the meeting to see and share it\.$/u', [
    'ar' => ['ملصق الاجتماع جاهز: {1}', 'افتحي الاجتماع لتريه وتشاركيه.'], 'fr' => ['Affiche de la réunion prête : {1}', 'Ouvrez la réunion pour la voir et la partager.'], 'pt' => ['Cartaz da reunião pronto: {1}', 'Abra a reunião para o ver e partilhar.'], 'sw' => ['Bango la mkutano liko tayari: {1}', 'Fungua mkutano ulione na kulishiriki.']]],
  ['/^(.+): tomorrow$/u', '/^(.*)$/u', [
    'ar' => ['{1}: غدًا', '{1}'], 'fr' => ['{1} : demain', '{1}'], 'pt' => ['{1}: amanhã', '{1}'], 'sw' => ['{1}: kesho', '{1}']]],
  ['/^(.+): in 1 hour$/u', '/^(.*)$/u', [
    'ar' => ['{1}: بعد ساعة', '{1}'], 'fr' => ['{1} : dans 1 heure', '{1}'], 'pt' => ['{1}: daqui a 1 hora', '{1}'], 'sw' => ['{1}: baada ya saa 1', '{1}']]],
  ['/^(.+): starting now$/u', '/^Open WDOS and tap Join the video meeting\.$/u', [
    'ar' => ['{1}: يبدأ الآن', 'افتحي WDOS واضغطي على الانضمام إلى الاجتماع بالفيديو.'], 'fr' => ['{1} : commence maintenant', 'Ouvrez WDOS et appuyez sur Rejoindre la réunion vidéo.'], 'pt' => ['{1}: começa agora', 'Abra o WDOS e toque em Entrar na reunião por vídeo.'], 'sw' => ['{1}: inaanza sasa', 'Fungua WDOS na ubonyeze Jiunge na mkutano wa video.']]],
  ['/^Due in 2 days: (.+)$/u', '/^Finish it and submit it before the due date\.$/u', [
    'ar' => ['موعدها بعد يومين: {1}', 'أنجزيها وأرسليها قبل الموعد.'], 'fr' => ['À rendre dans 2 jours : {1}', 'Terminez-la et soumettez-la avant la date prévue.'], 'pt' => ['Prazo em 2 dias: {1}', 'Termine e envie antes do prazo.'], 'sw' => ['Inatakiwa baada ya siku 2: {1}', 'Ikamilishe na uiwasilishe kabla ya tarehe.']]],
  ['/^Overdue: (.+)$/u', '/^This task was due yesterday\.(.*)$/su', [
    'ar' => ['متأخرة: {1}', 'كان موعد هذه المهمة أمس. أنجزيها أو أخبري من أسندها إليكِ بما يؤخّرها.'], 'fr' => ['En retard : {1}', "Cette tâche était à rendre hier. Terminez-la ou dites à la personne qui l'a confiée ce qui bloque."], 'pt' => ['Atrasada: {1}', 'Esta tarefa era para ontem. Termine-a ou diga a quem a deu o que a está a atrasar.'], 'sw' => ['Imechelewa: {1}', 'Kazi hii ilitakiwa jana. Ikamilishe au mwambie aliyekupa kinachokuchelewesha.']]],
  ['/^Waiting for your review: (.+)$/u', '/^(.+) submitted this task two days ago\.$/u', [
    'ar' => ['بانتظار مراجعتك: {1}', 'أرسلت {1} هذه المهمة قبل يومين.'], 'fr' => ['En attente de votre examen : {1}', '{1} a soumis cette tâche il y a deux jours.'], 'pt' => ['À espera da sua revisão: {1}', '{1} enviou esta tarefa há dois dias.'], 'sw' => ['Inasubiri ukaguzi wako: {1}', '{1} aliwasilisha kazi hii siku mbili zilizopita.']]],
  ['/^Unread message from (.+)$/u', '/^Open Messages in WDOS to read it and reply\.$/u', [
    'ar' => ['رسالة غير مقروءة من {1}', 'افتحي الرسائل في WDOS لقراءتها والرد عليها.'], 'fr' => ['Message non lu de {1}', 'Ouvrez Messages dans WDOS pour le lire et répondre.'], 'pt' => ['Mensagem não lida de {1}', 'Abra Mensagens no WDOS para a ler e responder.'], 'sw' => ['Ujumbe haujasomwa kutoka kwa {1}', 'Fungua Ujumbe katika WDOS uusome na ujibu.']]],
  ['/^Reminder: (.+)$/u', '/^Please read this announcement and press I have read this\.$/u', [
    'ar' => ['تذكير: {1}', 'يرجى قراءة هذا الإعلان والضغط على قرأت هذا.'], 'fr' => ['Rappel : {1}', "Lisez cette annonce et appuyez sur J'ai lu ce message."], 'pt' => ['Lembrete: {1}', 'Leia este anúncio e toque em Li esta mensagem.'], 'sw' => ['Kikumbusho: {1}', 'Tafadhali soma tangazo hili na ubonyeze Nimesoma hii.']]],
  // v109.13: voice calls
  ['/^Voice call from (.+)$/u', '/^(.*)$/u', [
    'ar' => ['مكالمة صوتية من {1}', '{1}'], 'fr' => ['Appel vocal de {1}', '{1}'], 'pt' => ['Chamada de voz de {1}', '{1}'], 'sw' => ['Simu ya sauti kutoka kwa {1}', '{1}']]],
  ['/^Missed call from (.+)$/u', '/^Open Calls in WDOS to ring back\.$/u', [
    'ar' => ['مكالمة فائتة من {1}', 'افتحي المكالمات في WDOS لمعاودة الاتصال.'], 'fr' => ['Appel manqué de {1}', 'Ouvrez Appels dans WDOS pour rappeler.'], 'pt' => ['Chamada perdida de {1}', 'Abra Chamadas no WDOS para ligar de volta.'], 'sw' => ['Simu uliyokosa kutoka kwa {1}', 'Fungua Simu katika WDOS ili upige tena.']]],
  // v109.22: the daily thought
  ['/^Thought for today: (.+)$/u', '/^(.*)$/su', [
    'ar' => ['فكرة اليوم: {1}', '{1}'], 'fr' => ['Pensée du jour : {1}', '{1}'], 'pt' => ['Pensamento do dia: {1}', '{1}'], 'sw' => ['Wazo la leo: {1}', '{1}']]],
  // v109.24: group calls
  ['/^Group call from (.+)$/u', '/^(?:(.+)\. )?Tap to join the call\.$/u', [
    'ar' => ['مكالمة جماعية من {1}', 'اضغطي للانضمام إلى المكالمة.'], 'fr' => ['Appel de groupe de {1}', "Touchez pour rejoindre l'appel."], 'pt' => ['Chamada de grupo de {1}', 'Toque para entrar na chamada.'], 'sw' => ['Simu ya kikundi kutoka kwa {1}', 'Gusa ili ujiunge na simu.']]],
  ['/^Missed group call from (.+)$/u', '/^(.*)$/su', [
    'ar' => ['مكالمة جماعية فائتة من {1}', 'افتحي المكالمات في WDOS للانضمام إن كانت المكالمة جارية.'], 'fr' => ['Appel de groupe manqué de {1}', "Ouvrez Appels dans WDOS pour rejoindre l'appel s'il est encore en cours."], 'pt' => ['Chamada de grupo perdida de {1}', 'Abra Chamadas no WDOS para entrar se a chamada ainda estiver a decorrer.'], 'sw' => ['Simu ya kikundi uliyokosa kutoka kwa {1}', 'Fungua Simu ndani ya WDOS ili ujiunge kama simu bado inaendelea.']]],
  // v109.33: her next monthly course has opened
  ['/^New course open: (.+)$/u', '/^Course (\d+) of 12 is now open for you\./u', [
    'ar' => ['دورة جديدة مفتوحة: {1}', 'الدورة {1} من 12 مفتوحة لكِ الآن. خمسة دروس قصيرة، ثم اختبار للحصول على شهادتك.'], 'fr' => ['Nouveau cours ouvert : {1}', 'Le cours {1} sur 12 est maintenant ouvert pour vous. Cinq courtes leçons, puis un quiz pour votre certificat.'], 'pt' => ['Novo curso aberto: {1}', 'O curso {1} de 12 já está aberto para si. Cinco lições curtas e depois um questionário para o seu certificado.'], 'sw' => ['Kozi mpya imefunguliwa: {1}', 'Kozi ya {1} kati ya 12 sasa imefunguliwa kwako. Masomo matano mafupi, kisha jaribio kwa ajili ya cheti chako.']]],
  // v109.34: the envoy is told her candidate was approved
  ['/^(.+) is now a volunteer leader$/u', '/^HQ approved her as (.+)\. Thank you for bringing her in\.$/u', [
    'ar' => ['{1} أصبحت الآن قائدة متطوعة', 'وافق المقر عليها بصفة {1}. شكراً لأنك جلبتِها.'], 'fr' => ['{1} est maintenant responsable bénévole', 'Le siège l’a approuvée comme {1}. Merci de l’avoir amenée.'], 'pt' => ['{1} é agora líder voluntária', 'A sede aprovou-a como {1}. Obrigada por a ter trazido.'], 'sw' => ['{1} sasa ni kiongozi wa kujitolea', 'HQ imemwidhinisha kama {1}. Asante kwa kumleta.']]],
  // v109.38: news for the person who referred a candidate
  ['/^(.+) has not signed in for 3 days$/u', '/^She joined through your link but has not opened WDOS in 3 days\./u', [
    'ar' => ['{1} لم تسجّل الدخول منذ 3 أيام', 'انضمّت عبر رابطك لكنها لم تفتح WDOS منذ 3 أيام. أرسلي لها رسالة متابعة قصيرة.'],
    'fr' => ['{1} ne s\'est pas connectée depuis 3 jours', 'Elle a rejoint par votre lien mais n\'a pas ouvert WDOS depuis 3 jours. Envoyez-lui un court message de suivi.'],
    'pt' => ['{1} não entra há 3 dias', 'Ela juntou-se pelo seu link mas não abre o WDOS há 3 dias. Envie-lhe uma mensagem curta de acompanhamento.'],
    'sw' => ['{1} hajaingia kwa siku 3', 'Alijiunga kupitia kiungo chako lakini hajafungua WDOS kwa siku 3. Mtumie ujumbe mfupi wa kufuatilia.']]],
  ['/^(.+) did not finish her activation$/u', '/^Her activation days ended before she finished\./u', [
    'ar' => ['{1} لم تُكمل التفعيل', 'انتهت مدة تفعيلها ذات الأيام الثلاثة قبل أن تُكمله. أرسلي لها رسالة متابعة قصيرة لتشجيعها.'],
    'fr' => ['{1} n\'a pas terminé son activation', 'Le temps de son activation de 3 jours s\'est terminé avant qu\'elle ne finisse. Envoyez-lui un court message pour l\'encourager.'],
    'pt' => ['{1} não terminou a ativação', 'O tempo da ativação de 3 dias terminou antes de ela concluir. Envie-lhe uma mensagem curta para a encorajar.'],
    'sw' => ['{1} hakumaliza uanzishaji wake', 'Muda wa uanzishaji wake wa siku 3 uliisha kabla hajamaliza. Mtumie ujumbe mfupi kumtia moyo.']]],
  ['/^(.+) passed her activation$/u', '/^She scored (\d+) of 100\./u', [
    'ar' => ['{1} نجحت في التفعيل', 'حصلت على {1} من 100. سيقرّر مقر WODDI الآن بشأن مقعدها.'],
    'fr' => ['{1} a réussi son activation', 'Elle a obtenu {1} sur 100. Le siège de WODDI va maintenant décider de son poste.'],
    'pt' => ['{1} passou na ativação', 'Ela obteve {1} em 100. A sede da WODDI vai agora decidir o seu cargo.'],
    'sw' => ['{1} amefaulu uanzishaji wake', 'Amepata alama {1} kati ya 100. Makao Makuu ya WODDI sasa yataamua nafasi yake.']]],
  ['/^(.+) was not appointed this time$/u', '/^WODDI HQ recorded this outcome: (.+)\. You can send her a short message\.$/u', [
    'ar' => ['{1} لم تُعيَّن هذه المرة', 'سجّل مقر WODDI هذه النتيجة: {1}. يمكنك إرسال رسالة قصيرة لها.'],
    'fr' => ['{1} n\'a pas été nommée cette fois', 'Le siège de WODDI a noté ce résultat : {1}. Vous pouvez lui envoyer un court message.'],
    'pt' => ['{1} não foi nomeada desta vez', 'A sede da WODDI registou este resultado: {1}. Pode enviar-lhe uma mensagem curta.'],
    'sw' => ['{1} hakuteuliwa safari hii', 'Makao Makuu ya WODDI yamerekodi matokeo haya: {1}. Unaweza kumtumia ujumbe mfupi.']]],
  // v109.109: Institute cohort referral drive
  ['/^(.+) starts on (\d\d\/\d\d\/\d{4})$/u', '/^Share your referral link so more women can join\. (\d+) days to go\./u', [
    'ar' => ['{1} يبدأ في {2}', 'شاركي رابط الإحالة الخاص بك لتنضم نساء أكثر. بقي {1} يوماً. افتحي لوحتك لنسخ رابطك.'],
    'fr' => ['{1} commence le {2}', 'Partagez votre lien de parrainage pour que davantage de femmes s\'inscrivent. Il reste {1} jours. Ouvrez votre tableau de bord pour copier votre lien.'],
    'pt' => ['{1} começa a {2}', 'Partilhe o seu link de indicação para que mais mulheres se inscrevam. Faltam {1} dias. Abra o seu painel para copiar o seu link.'],
    'sw' => ['{1} inaanza tarehe {2}', 'Shiriki kiungo chako cha rufaa ili wanawake wengi zaidi wajiunge. Zimebaki siku {1}. Fungua dashibodi yako kunakili kiungo chako.']]],
  ['/^(.+) joined through your link$/u', '/^(.+)\.$/u', [
    'ar' => ['{1} انضمت عبر رابطك', '{1}.'],
    'fr' => ['{1} s\'est inscrite grâce à votre lien', '{1}.'],
    'pt' => ['{1} inscreveu-se através do seu link', '{1}.'],
    'sw' => ['{1} amejiunga kupitia kiungo chako', '{1}.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live invitation: (.+)$/u', '/^(.+) invites you to a (video meeting|voice call|meeting) on WDOS, (.+)\\. It is on your dashboard with a countdown\\. Join there when it starts\\.$/u', [
    'ar' => ['دعوة WDOS Live: {1}', 'تدعوكِ {1} إلى اجتماع على WDOS، {3}. يظهر على لوحتك مع عدّ تنازلي. انضمي من هناك عند بدايته.'],
    'fr' => ['Invitation WDOS Live : {1}', '{1} vous invite à une réunion sur WDOS, {3}. Elle est sur votre tableau de bord avec un compte à rebours. Rejoignez-la de là quand elle commence.'],
    'pt' => ['Convite WDOS Live: {1}', '{1} convida-a para uma reunião no WDOS, {3}. Está no seu painel com uma contagem decrescente. Entre a partir daí quando começar.'],
    'sw' => ['Mwaliko wa WDOS Live: {1}', '{1} anakualika kwenye mkutano wa WDOS, {3}. Uko kwenye dashibodi yako pamoja na muda unaosalia. Jiunge hapo ukianza.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live now: (.+)$/u', '/^(.+) is calling you into a (video meeting|voice call|meeting) on WDOS now\\. Join from your dashboard or the link\\.$/u', [
    'ar' => ['WDOS Live الآن: {1}', 'تدعوكِ {1} إلى اجتماع على WDOS الآن. انضمي من لوحتك أو من الرابط.'],
    'fr' => ['WDOS Live maintenant : {1}', '{1} vous appelle à une réunion sur WDOS maintenant. Rejoignez-la depuis votre tableau de bord ou le lien.'],
    'pt' => ['WDOS Live agora: {1}', '{1} está a chamá-la para uma reunião no WDOS agora. Entre pelo seu painel ou pela ligação.'],
    'sw' => ['WDOS Live sasa: {1}', '{1} anakuita kwenye mkutano wa WDOS sasa. Jiunge kupitia dashibodi yako au kiungo.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live starting now: (.+)$/u', '/^The (video meeting|voice call|meeting) is starting\\. Join now from your WDOS dashboard or the link\\.$/u', [
    'ar' => ['WDOS Live يبدأ الآن: {1}', 'بدأ الاجتماع. انضمي الآن من لوحتك على WDOS أو من الرابط.'],
    'fr' => ['WDOS Live commence : {1}', 'La réunion commence. Rejoignez-la maintenant depuis votre tableau de bord WDOS ou le lien.'],
    'pt' => ['WDOS Live a começar: {1}', 'A reunião está a começar. Entre agora pelo seu painel do WDOS ou pela ligação.'],
    'sw' => ['WDOS Live unaanza sasa: {1}', 'Mkutano unaanza. Jiunge sasa kupitia dashibodi yako ya WDOS au kiungo.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live in 15 minutes: (.+)$/u', '/^Begins at (.+)\\. The room opens now: check your sound and camera, then join\\.$/u', [
    'ar' => ['WDOS Live بعد 15 دقيقة: {1}', 'يبدأ عند {1}. الغرفة مفتوحة الآن: تحقّقي من الصوت والكاميرا ثم انضمي.'],
    'fr' => ['WDOS Live dans 15 minutes : {1}', 'Début à {1}. La salle ouvre maintenant : vérifiez votre son et votre caméra, puis rejoignez.'],
    'pt' => ['WDOS Live dentro de 15 minutos: {1}', 'Começa às {1}. A sala abre agora: verifique o som e a câmara e entre.'],
    'sw' => ['WDOS Live baada ya dakika 15: {1}', 'Unaanza saa {1}. Chumba kinafunguliwa sasa: angalia sauti na kamera, kisha ujiunge.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live in one hour: (.+)$/u', '/^Begins at (.+)\\. It is on your WDOS dashboard with the Join button\\.$/u', [
    'ar' => ['WDOS Live بعد ساعة: {1}', 'يبدأ عند {1}. يظهر على لوحتك في WDOS مع زر الانضمام.'],
    'fr' => ['WDOS Live dans une heure : {1}', 'Début à {1}. Elle est sur votre tableau de bord WDOS avec le bouton Rejoindre.'],
    'pt' => ['WDOS Live dentro de uma hora: {1}', 'Começa às {1}. Está no seu painel do WDOS com o botão Entrar.'],
    'sw' => ['WDOS Live baada ya saa moja: {1}', 'Unaanza saa {1}. Uko kwenye dashibodi yako ya WDOS pamoja na kitufe cha Jiunge.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live today: (.+)$/u', '/^The (video meeting|voice call|meeting) is today at (.+)\\. See you there\\.$/u', [
    'ar' => ['WDOS Live اليوم: {1}', 'الاجتماع اليوم عند {2}. نراكِ هناك.'],
    'fr' => ['WDOS Live aujourd’hui : {1}', 'La réunion a lieu aujourd’hui à {2}. À tout à l’heure.'],
    'pt' => ['WDOS Live hoje: {1}', 'A reunião é hoje às {2}. Até lá.'],
    'sw' => ['WDOS Live leo: {1}', 'Mkutano ni leo saa {2}. Tuonane huko.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live tomorrow: (.+)$/u', '/^The (video meeting|voice call|meeting) is tomorrow, (.+)\\.$/u', [
    'ar' => ['WDOS Live غدًا: {1}', 'الاجتماع غدًا، {2}.'],
    'fr' => ['WDOS Live demain : {1}', 'La réunion a lieu demain, {2}.'],
    'pt' => ['WDOS Live amanhã: {1}', 'A reunião é amanhã, {2}.'],
    'sw' => ['WDOS Live kesho: {1}', 'Mkutano ni kesho, {2}.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live in (\\d+) days: (.+)$/u', '/^(\\d+) days to the (video meeting|voice call|meeting), (.+)\\. It is on your dashboard with a countdown\\.$/u', [
    'ar' => ['WDOS Live بعد {1} أيام: {2}', 'بقي {1} أيام على الاجتماع، {3}. يظهر على لوحتك مع عدّ تنازلي.'],
    'fr' => ['WDOS Live dans {1} jours : {2}', 'Plus que {1} jours avant la réunion, {3}. Elle est sur votre tableau de bord avec un compte à rebours.'],
    'pt' => ['WDOS Live dentro de {1} dias: {2}', 'Faltam {1} dias para a reunião, {3}. Está no seu painel com uma contagem decrescente.'],
    'sw' => ['WDOS Live baada ya siku {1}: {2}', 'Siku {1} kabla ya mkutano, {3}. Uko kwenye dashibodi yako pamoja na muda unaosalia.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live minutes: (.+)$/u', '/^The meeting has ended and its minutes are ready\\. Open them to read the decisions and action points\\.$/u', [
    'ar' => ['محضر WDOS Live: {1}', 'انتهى الاجتماع ومحضره جاهز. افتحيه لقراءة القرارات والمهام.'],
    'fr' => ['Compte rendu WDOS Live : {1}', 'La réunion est terminée et son compte rendu est prêt. Ouvrez-le pour lire les décisions et les actions.'],
    'pt' => ['Ata WDOS Live: {1}', 'A reunião terminou e a ata está pronta. Abra-a para ler as decisões e as ações.'],
    'sw' => ['Kumbukumbu za WDOS Live: {1}', 'Mkutano umemalizika na kumbukumbu zake ziko tayari. Zifungue usome maamuzi na hatua za kuchukua.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live new time: (.+)$/u', '/^The meeting has moved to (.+)\\. See your WDOS dashboard\\.$/u', [
    'ar' => ['WDOS Live موعد جديد: {1}', 'نُقل الاجتماع إلى {1}. راجعي لوحتك على WDOS.'],
    'fr' => ['WDOS Live nouvelle heure : {1}', 'La réunion est déplacée au {1}. Voir votre tableau de bord WDOS.'],
    'pt' => ['WDOS Live nova hora: {1}', 'A reunião passou para {1}. Veja o seu painel do WDOS.'],
    'sw' => ['WDOS Live muda mpya: {1}', 'Mkutano umehamishiwa {1}. Angalia dashibodi yako ya WDOS.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live update: (.+)$/u', '/^The meeting details were updated\\. It is on (.+)\\. See your WDOS dashboard\\.$/u', [
    'ar' => ['WDOS Live تحديث: {1}', 'تغيّرت تفاصيل الاجتماع. موعده {1}. راجعي لوحتك على WDOS.'],
    'fr' => ['WDOS Live mise à jour : {1}', 'Les détails de la réunion ont changé. Elle a lieu le {1}. Voir votre tableau de bord WDOS.'],
    'pt' => ['WDOS Live atualizada: {1}', 'Os detalhes da reunião mudaram. É em {1}. Veja o seu painel do WDOS.'],
    'sw' => ['WDOS Live imesasishwa: {1}', 'Maelezo ya mkutano yamebadilishwa. Ni {1}. Angalia dashibodi yako ya WDOS.']]],
  // v109.121: WDOS Live
  ['/^WDOS Live cancelled: (.+)$/u', '/^The meeting set for (.+?) is cancelled\\.(.*)$/u', [
    'ar' => ['WDOS Live أُلغي: {1}', 'أُلغي الاجتماع المحدّد في {1}.{2}'],
    'fr' => ['WDOS Live annulée : {1}', 'La réunion prévue le {1} est annulée.{2}'],
    'pt' => ['WDOS Live cancelada: {1}', 'A reunião marcada para {1} foi cancelada.{2}'],
    'sw' => ['WDOS Live umeghairiwa: {1}', 'Mkutano uliopangwa {1} umeghairiwa.{2}']]],
];
/* One entry per template above, in the same order: its key, its name on the Communications page, the English wording,
 * and what {1} and {2} stand for. WODDI HQ can replace any wording in any language; the change is logged. */
const NOTE_META = [
  ['birthday', 'Birthday greeting', 'Happy birthday, {1}', 'Everyone at WODDI HQ is celebrating you today. Thank you for all you give to your network.', '{1} is the first name.'],
  ['journey_reminder', 'Onboarding reminder', 'Your next WODDI step is ready', '{1}, one short step is waiting in your seven-day journey. You can read it or listen to it.', '{1} is the first name.'],
  ['journey_extension', 'Onboarding: more time given', 'You have more time for your seven days', '{1}, WDOS has given you {2} more days by itself. Open your journey and continue where you stopped.', '{1} is the first name, {2} the number of days.'],
  ['activation', 'Activation: now an active member', 'You are now an active WODDI member', 'You finished your seven days, {1}. Welcome. Your chapter and your network are open to you.', '{1} is the first name.'],
  ['referral_verified', 'Referral completed the seven days', '{1} completed the seven days', 'A woman you invited is now an active member. This counts as a verified referral.', '{1} is the invited woman\'s first name.'],
  ['welcome', 'Welcome on registration', 'Welcome to {1}, {2}', 'Your membership number is {1}. Add your photograph and switch on notifications to finish setting up.', 'Title: {1} is the network, {2} the first name. Message: {1} is the membership number.'],
  ['chapter_moved', 'Moved to another chapter', 'You have moved to a new chapter', 'WODDI HQ moved you to {1}. Your membership history is kept.', '{1} is the chapter.'],
  ['chapter_placed', 'Chapter placement confirmation', 'You have been placed in a chapter', 'Your chapter is {1}. Open it to meet your chapter.', '{1} is the chapter.'],
  ['task_due', 'Task deadline notification', 'Due today: {1}', 'This task is due today.', '{1} is the task.'],
  ['photo_nudge', 'Photograph reminder', 'Add your photograph', '{1}, your profile still has no photograph. It takes a minute and helps your leaders recognise you.', '{1} is the first name.'],
  ['meet_approved', 'Video meeting approved', '{1}: approved', '{1}. The Join button is ready now.', 'Title: {1} is the meeting. Message: {1} is the date and time.'],
  ['meet_invited', 'Invited to a video meeting', 'You are invited: {1}', '{1}', 'Title: {1} is the meeting. Message: {1} is the date and time.'],
  ['meet_declined', 'Video meeting not approved', '{1}: not approved', '{1}', 'Title: {1} is the meeting. Message: {1} is the note from HQ.'],
  ['meet_hq', 'Video meeting request or cancellation (HQ)', '{1}: meeting request', '{1}', '{1} is the meeting.'],
  ['meet_cancelled', 'Meeting cancelled', 'Cancelled: {1}', '{1}', '{1} is the meeting.'],
  ['meet_minutes', 'Video meeting minutes', 'Minutes: {1}', '{1} attended.', 'Title: {1} is the meeting. Message: {1} is the number who attended.'],
  ['meet_flier', 'Meeting flier ready', 'Meeting flier ready: {1}', 'Open the meeting to see and share it.', 'Title: {1} is the meeting.'],
  ['meet_day', 'Video meeting reminder: the day before', '{1}: tomorrow', '{1}', 'Title: {1} is the meeting. Message: {1} is the date and time.'],
  ['meet_hour', 'Video meeting reminder: one hour before', '{1}: in 1 hour', '{1}', 'Title: {1} is the meeting. Message: {1} is the date and time.'],
  ['meet_now', 'Video meeting reminder: starting now', '{1}: starting now', 'Open WDOS and tap Join the video meeting.', '{1} is the meeting.'],
  ['task_soon', 'Task due in 2 days', 'Due in 2 days: {1}', 'Finish it and submit it before the due date.', '{1} is the task.'],
  ['task_overdue', 'Task overdue', 'Overdue: {1}', 'This task was due yesterday. Complete it or tell the assigner what is holding it.', '{1} is the task.'],
  ['task_review', 'Submitted task waiting for review', 'Waiting for your review: {1}', '{1} submitted this task two days ago.', 'Title: {1} is the task. Message: {1} is the person.'],
  ['dm_unread', 'Unread message reminder', 'Unread message from {1}', 'Open Messages in WDOS to read it and reply.', '{1} is the sender.'],
  ['ann_reminder', 'Announcement reminder', 'Reminder: {1}', 'Please read this announcement and press I have read this.', '{1} is the announcement.'],
  ['call_in', 'Voice call ringing', 'Voice call from {1}', '{1}', 'Title: {1} is the caller. Message: {1} is her role.'],
  ['call_missed', 'Missed voice call', 'Missed call from {1}', 'Open Calls in WDOS to ring back.', '{1} is the caller.'],
  ['daily_thought', 'Thought for today', 'Thought for today: {1}', '{1}', '{1} is the day\'s headline; the message is its key thought.'],
  ['gcall_in', 'Group call ringing', 'Group call from {1}', 'Tap to join the call.', '{1} is the person calling.'],
  ['gcall_missed', 'Missed group call', 'Missed group call from {1}', 'Open Calls in WDOS to join if the call is still on.', '{1} is the person who called.'],
  ['course_open', 'Monthly course opened', 'New course open: {1}', 'Course {1} of 12 is now open for you. Five short lessons, then a quiz for your certificate.', 'Title: {1} is the course. Message: {1} is its number.'],
  ['envoy_approved', 'Envoy: candidate approved', '{1} is now a volunteer leader', 'HQ approved her as {1}. Thank you for bringing her in.', 'Title: {1} is the candidate. Message: {1} is her seat.'],
  ['ref_nosign', 'Referrer: candidate not signing in', '{1} has not signed in for 3 days', 'She joined through your link but has not opened WDOS in 3 days. Send her a short follow-up message.', '{1} is the candidate.'],
  ['ref_stalled', 'Referrer: activation not finished', '{1} did not finish her activation', 'Her activation days ended before she finished. Send her a short follow-up message to encourage her.', '{1} is the candidate.'],
  ['ref_passed', 'Referrer: candidate passed activation', '{1} passed her activation', 'She scored {1} of 100. WODDI HQ will now decide on her seat.', 'Title: {1} is the candidate. Message: {1} is her score.'],
  ['ref_outcome', 'Referrer: candidate not appointed', '{1} was not appointed this time', 'WODDI HQ recorded this outcome: {1}. You can send her a short message.', 'Title: {1} is the candidate. Message: {1} is the outcome.'],
  ['cohort_reminder', 'Institute cohort: referral reminder to leaders', '{1} starts on {2}', 'Share your referral link so more women can join. {1} days to go. Open your dashboard to copy your link.', 'Title: {1} is the cohort, {2} the start date. Message: {1} is the number of days left.'],
  ['cohort_joined', 'Institute cohort: someone joined through a leader\'s link', '{1} joined through your link', '{1}.', 'Title: {1} is the person. Message: {1} is the cohort.'],
  ['live_invite', 'WDOS Live: invitation', 'WDOS Live invitation: {1}', '{1} invites you to a video meeting on WDOS, {3}. It is on your dashboard with a countdown. Join there when it starts.', 'Title: {1} is the meeting. Message: {1} is the host, {3} the date and time.'],
  ['live_now', 'WDOS Live: called in now', 'WDOS Live now: {1}', '{1} is calling you into a video meeting on WDOS now. Join from your dashboard or the link.', 'Title: {1} is the meeting. Message: {1} is the host.'],
  ['live_start', 'WDOS Live: starting now', 'WDOS Live starting now: {1}', 'The meeting is starting. Join now from your WDOS dashboard or the link.', '{1} is the meeting.'],
  ['live_15', 'WDOS Live: 15 minutes before', 'WDOS Live in 15 minutes: {1}', 'Begins at {1}. The room opens now: check your sound and camera, then join.', 'Title: {1} is the meeting. Message: {1} is the time.'],
  ['live_60', 'WDOS Live: one hour before', 'WDOS Live in one hour: {1}', 'Begins at {1}. It is on your WDOS dashboard with the Join button.', 'Title: {1} is the meeting. Message: {1} is the time.'],
  ['live_today', 'WDOS Live: on the morning', 'WDOS Live today: {1}', 'The meeting is today at {2}. See you there.', 'Title: {1} is the meeting. Message: {2} is the time.'],
  ['live_d1', 'WDOS Live: the day before', 'WDOS Live tomorrow: {1}', 'The meeting is tomorrow, {2}.', 'Title: {1} is the meeting. Message: {2} is the date and time.'],
  ['live_days', 'WDOS Live: days to go', 'WDOS Live in {1} days: {2}', '{1} days to the meeting, {3}. It is on your dashboard with a countdown.', 'Title: {1} days, {2} the meeting. Message: {1} days, {3} the date.'],
  ['live_minutes', 'WDOS Live: minutes ready', 'WDOS Live minutes: {1}', 'The meeting has ended and its minutes are ready. Open them to read the decisions and action points.', '{1} is the meeting.'],
  ['live_moved', 'WDOS Live: new time', 'WDOS Live new time: {1}', 'The meeting has moved to {1}. See your WDOS dashboard.', 'Title: {1} is the meeting. Message: {1} is the new date and time.'],
  ['live_updated', 'WDOS Live: details changed', 'WDOS Live update: {1}', 'The meeting details were updated. It is on {1}. See your WDOS dashboard.', 'Title: {1} is the meeting. Message: {1} is the date and time.'],
  ['live_cancel', 'WDOS Live: cancelled', 'WDOS Live cancelled: {1}', 'The meeting set for {1} is cancelled.{2}', 'Title: {1} is the meeting. Message: {1} is the date, {2} the reason given.'],
];
/** Wordings WODDI HQ has approved in place of the built-in ones: [key][lang] = [title, body]. */
function note_overrides(): array {
  static $o = null;
  if ($o === null) { $o = []; try { foreach (rows('SELECT tkey, lang, title, body FROM message_templates') as $r) $o[$r['tkey']][$r['lang']] = [$r['title'], $r['body']]; } catch (PDOException $e) { /* before the table exists */ } }
  return $o;
}
/** The message in one language (English included when HQ has changed the English wording), or null to send it as written. */
function note_in(string $lang, string $title, string $body): ?array {
  foreach (NOTE_TEMPLATES as $i => [$rt, $rb, $tr]) {
    if (!preg_match($rt, $title, $mt) || !preg_match($rb, $body, $mb)) continue;
    $fill = fn(string $s, array $m) => preg_replace_callback('/\{(\d)\}/', fn($x) => $m[(int) $x[1]] ?? '', $s);
    $own = note_overrides()[NOTE_META[$i][0]][$lang] ?? null; $use = $own ?? ($tr[$lang] ?? null);
    return $use ? [$fill($use[0], $mt), $fill($use[1], $mb)] : null;
  }
  return null;
}
