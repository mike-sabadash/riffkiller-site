/* Riff Check i18n. English is the page's own text; Russian is looked up by the English string.
   Language: ?lang=ru|en, then the saved choice, then English. Loaded before the page scripts. */
(function () {
  'use strict';
  var RU = {
    "Playing the right notes, but something still": "Ноты правильные, а звучит всё равно",
    "sounds wrong?": "не так?",
    "How it": "Как это",
    "works": "работает",
    "Not another": "Не очередной",
    "generic guitar lesson.": "урок «для всех».",
    "Who's checking": "Кто проверяет",
    "What’s in": "Что будет",
    "your video.": "в вашем видео.",
    "your riff?": "ваш рифф?",
    "One riff.": "Один рифф.",
    "One focused improvement.": "Одно точное улучшение.",
    "Get your": "Заказать",
    "Riff Check": "Riff Check",

    // ---- landing --------------------------------------------------------
    'Riff Check — personal video feedback on your guitar riff': 'Riff Check — персональный видеоразбор вашего гитарного риффа',
    'Test mode: payments are simulated and no money is charged.': 'Тестовый режим: оплата имитируется, деньги не списываются.',
    'Riff Check home': 'Riff Check — главная',
    'Send your riff': 'Заказать',
    'Riff Killer promotion': 'Акция Riff Killer',
    'Interactive tabs': 'Интерактивные табы',
    'Left & right hand views': 'Ракурсы левой и правой руки',
    'Normal & slow playback': 'Обычный и замедленный темп',
    'Progress tracking': 'Отслеживание прогресса',
    'Riff Killer early access. $63 per year instead of $90. Access starts January 1, 2027. Offer ends December 1. Get the deal.': 'Ранний доступ Riff Killer. $63 в год вместо $90. Доступ с 1 января 2027 года. Акция до 1 декабря. Перейти к тарифам.',
    'Black Friday · Early access': 'Чёрная пятница · Ранний доступ',
    '/ year': '/ год',
    'Access starts': 'Доступ с',
    'Jan 1, 2027': '1 янв. 2027',
    'Offer ends': 'Акция до',
    'Dec 1': '1 дек.',
    'Get the deal': 'К тарифам',
    'Your riff.': 'Твой рифф.',
    'My video': 'Мой',
    'review.': 'видеоразбор.',
    'Mike Sabadash · Guitarist': 'Майк Сабадаш · гитарист',
    'Send a short video of yourself playing one riff. I’ll show you what to fix and how to practice it.': 'Пришли короткое видео, где ты играешь один рифф. Я покажу, что исправить и как это отработать.',
    'Get my riff reviewed': 'Получить разбор',
    'Within': 'В течение',
    'per riff': 'за рифф',
    'Delivered within': 'Ответ в течение',
    'business days': 'рабочих дней',
    'Get My Riff Check': 'Заказать Riff Check',
    "What a Riff Check looks like: your take, three things I'd fix": 'Как выглядит Riff Check: ваш дубль и три вещи, которые я бы исправил',
    'You rush the pickup into bar 2. Count it out loud once, then let the riff breathe.': 'Затакт во второй такт уходит вперёд. Посчитайте вслух один раз и дайте риффу дышать.',
    'Timing': 'Ритм',
    'Open strings ring between the chords. Rest the edge of your picking hand on them.': 'Между аккордами звенят открытые струны. Положите на них ребро правой руки.',
    'Muting': 'Глушение',
    'Every note hits at the same volume. Dig into the accent, play the rest lighter.': 'Все ноты одной громкости. Акцент — сильнее, остальное — легче.',
    'Attack': 'Атака',
    'Playing the right notes, but something still sounds wrong?': 'Ноты правильные, а звучит всё равно не так?',
    "Most of the time it isn't the notes. It's the timing, the attack, the muting, the way a bend lands. Those are hard to hear in your own playing — and quick to spot for someone who has played these riffs for years.": 'Чаще всего дело не в нотах. Дело в ритме, атаке, глушении, в том, как доходит бенд. В своей игре это трудно услышать — а тому, кто играет эти риффы годами, видно сразу.',
    'Things I listen for': 'На что я обращаю внимание',
    'Previous bands': 'Предыдущие группы',
    'Next bands': 'Следующие группы',
    'Timing and groove': 'Ритм и грув',
    'Palm muting': 'Palm muting',
    'String noise': 'Лишние призвуки',
    'Accents and attack': 'Акценты и атака',
    'Bends and vibrato': 'Бенды и вибрато',
    'Picking hand': 'Правая рука',
    'Fingering': 'Аппликатура',
    'Tension': 'Зажатость',
    'How it works': 'Как это работает',
    'Record': 'Запишите',
    'Record yourself playing one riff. Your phone camera is enough.': 'Снимите, как играете один рифф. Камеры телефона достаточно.',
    'Send': 'Отправьте',
    "Upload your video and tell me what you're struggling with.": 'Загрузите видео и напишите, что не получается.',
    'Improve': 'Исправьте',
    'Get a personal video response showing what to fix and how to practice it.': 'Получите личный видеоответ: что исправить и как это отработать.',
    'Not another generic guitar lesson.': 'Не очередной урок «для всех».',
    'Personal feedback on your playing.': 'Разбор именно вашей игры.',
    'A focused breakdown of your main mistakes.': 'Главные ошибки — по делу, без воды.',
    'A demonstration of the correct technique.': 'Показываю, как играть правильно.',
    'Practical exercises you can use immediately.': 'Упражнения, которые можно начать сразу.',
    'Sample Riff Check, recorded for this page.': 'Пример Riff Check, записанный для этой страницы.',
    'Portrait of Mike Sabadash': 'Портрет Майка Сабадаша',
    "Who's checking your riff?": 'Кто проверяет ваш рифф?',
    'Mike Sabadash': 'Майк Сабадаш',
    "Guitarist, music producer and the player behind the riff videos you've seen on Instagram, Facebook and YouTube. Classic rock, blues and blues-rock — AC/DC, Led Zeppelin, Black Sabbath, Van Halen.": 'Гитарист, музыкальный продюсер, автор роликов с риффами в Instagram, Facebook и YouTube. Классический рок, блюз и блюз-рок — AC/DC, Led Zeppelin, Black Sabbath, Van Halen.',
    'One riff. One focused improvement.': 'Один рифф. Одно точное улучшение.',
    'Keeping each check small is what makes real, personal feedback possible at this price.': 'Небольшой объём — это то, что позволяет давать настоящий личный разбор по такой цене.',
    'Included': 'Входит',
    'One riff or short phrase': 'Один рифф или короткая фраза',
    'Your video, up to 1 minute': 'Ваше видео до 1 минуты',
    'A personal video response from me': 'Мой личный видеоответ',
    'The fix, shown slowly, and exercises to practice it': 'Как исправить — медленно и наглядно, плюс упражнения',
    'Not included': 'Не входит',
    'Whole songs or several songs': 'Целые песни или несколько песен',
    'Full transcriptions or tabs': 'Полные транскрипции и табы',
    'Live calls or ongoing chat': 'Созвоны и бесконечная переписка',
    'Follow-up reviews of your next take': 'Повторные разборы следующего дубля',
    'Riff not on my list?': 'Нужного риффа нет в списке?',
    "Send it as a custom request. I'll look at it first and tell you if I can take it and at what price — you pay only after I say yes.": 'Отправьте его как отдельный запрос. Я посмотрю и скажу, возьмусь ли и за сколько, — платите только после моего «да».',
    'Get your Riff Check': 'Заказать Riff Check',
    'Order steps': 'Шаги заказа',
    'Riff': 'Рифф',
    'You': 'Вы',
    'Video': 'Видео',
    'Review': 'Проверка',
    'Which riff?': 'Какой рифф?',
    "Pick one I already play, or send a riff that's not on the list.": 'Выберите из тех, что я играю, или отправьте рифф не из списка.',
    'Riff type': 'Тип риффа',
    'From my list': 'Из моего списка',
    'Custom riff': 'Свой рифф',
    'Available riffs': 'Доступные риффы',
    "I'll review your request before any payment. Riffs that need a long study may get a different price.": 'Я посмотрю запрос до оплаты. Если рифф требует долгого разбора, цена может быть другой.',
    'Artist': 'Исполнитель',
    'Song': 'Песня',
    'Which part': 'Какой фрагмент',
    'e.g. the intro riff, the riff after the second chorus': 'например, рифф из вступления или после второго припева',
    'Link to the original': 'Ссылка на оригинал',
    'YouTube, Spotify…': 'YouTube, Spotify…',
    'Timecode': 'Таймкод',
    '(optional)': '(необязательно)',
    'Continue': 'Дальше',
    'About you and the riff': 'О вас и о риффе',
    'No account needed. Your order link comes by email.': 'Регистрация не нужна. Ссылка на заказ придёт на почту.',
    'First name': 'Имя',
    "I'll use it in your video.": 'Обращусь к вам по имени в видео.',
    'Email': 'Email',
    'For your confirmation and the finished video.': 'Для подтверждения и готового видео.',
    'What are you struggling with?': 'Что не получается?',
    "For example: my palm muting sounds messy, I can't keep the rhythm steady, or the riff doesn't sound like the original.": 'Например: palm muting звучит грязно, не держу ритм, или рифф звучит не как в оригинале.',
    '/ 500 — plain words are fine, no music theory needed.': '/ 500 — пишите простыми словами, теория не нужна.',
    'Back': 'Назад',
    'Your video': 'Ваше видео',
    'One take of the riff, up to 1 minute. MP4, MOV or WebM, up to': 'Один дубль риффа, до 1 минуты. MP4, MOV или WebM, до',
    'MB.': 'МБ.',
    'Before you upload': 'Перед загрузкой',
    'This is my own playing, or I have the right to send this video.': 'Это моя игра, или у меня есть право отправить это видео.',
    'I understand this is feedback on one riff, not a full lesson or a song transcription.': 'Я понимаю, что это разбор одного риффа, а не полноценный урок или транскрипция песни.',
    'I agree to the': 'Я принимаю',
    'Optional: email me practice tips and occasional offers. Unsubscribe any time.': 'Необязательно: присылайте мне советы по практике и иногда предложения. Отписаться можно в любой момент.',
    'Terms': 'Условия',
    'and to my video being stored privately as described in the': 'и согласен, что видео хранится приватно, как описано в',
    'Privacy Policy': 'Политике конфиденциальности',
    'Choose video': 'Выбрать видео',
    'or drop the file here': 'или перетащите файл сюда',
    'Retry upload': 'Повторить загрузку',
    'Choose another video': 'Выбрать другое видео',
    'Hold the phone sideways and keep both hands in the frame.': 'Держите телефон горизонтально, чтобы в кадре были обе руки.',
    "Play at the speed you're comfortable with — I'd rather hear it clean.": 'Играйте в удобном темпе — лучше чисто, чем быстро.',
    'Amp or headphones out, the sound just needs to be clear.': 'Через усилитель или выход на наушники — главное, чтобы звук был чистым.',
    'Check and send': 'Проверьте и отправьте',
    'Pay with': 'Способ оплаты',
    'Optional: you may share a short clip of my video and the feedback on social media. Without this, your video stays private.': 'По желанию: можно показать короткий фрагмент моего видео и разбора в соцсетях. Без этой галочки видео остаётся приватным.',
    "Mike Sabadash · 25+ years on guitar · 200K+ followers": "Майк Сабадаш · 25+ лет с гитарой · 200K+ подписчиков",
    "Send a short video of one riff. I’ll record a personal video: what keeps it from sounding like the record, and exactly how to fix it.": "Пришлите короткое видео одного риффа. Я запишу личное видео: что мешает ему звучать как в записи и как именно это исправить.",
    "Full refund if I can't review it": "Верну деньги, если не смогу разобрать",
    "Right notes can still sound wrong. In Riff DNA, the method I created, a riff is behaviour in time, not a list of notes: timing, pauses, attack, muting, the way a bend lands. Those are hard to hear in your own playing and quick to spot from the outside.": "Правильные ноты могут звучать неправильно. В Riff DNA — методе, который я создал, — рифф это поведение во времени, а не список нот: тайминг, паузы, атака, глушение, то, как ложится бенд. В своей игре это трудно услышать, а со стороны — видно сразу.",
    "Notice:": "Заметить:",
    "the 1–3 moments in your take that pull the riff off course.": "1–3 момента в вашем дубле, которые уводят рифф в сторону.",
    "Explain:": "Объяснить:",
    "why each one changes how the riff sounds.": "почему каждый из них меняет звучание риффа.",
    "Do:": "Сделать:",
    "the fix for your hands, played slowly on my guitar.": "исправление для рук, медленно на моей гитаре.",
    "Transfer:": "Перенести:",
    "an exercise for today that works on other riffs too.": "упражнение на сегодня, которое работает и на других риффах.",
    "25+ years playing classic rock, blues and blues-rock. 200K+ people follow my riff videos on Instagram, Facebook and YouTube. I created Riff DNA, a method for hearing what makes a riff sound like itself, and every Riff Check is built on it.": "Больше 25 лет играю классический рок, блюз и блюз-рок. Мои видео с риффами смотрят 200K+ подписчиков в Instagram, Facebook и YouTube. Я создал Riff DNA — метод, который помогает услышать, что делает рифф самим собой, и каждый Riff Check построен на нём.",
    "What is Riff DNA?": "Что такое Riff DNA?",
    "My method for learning riffs by how they behave, not only by their notes: Scan, Split, Isolate, Decode, Mutate, Return. In a Riff Check I use it to find the few things that make your take sound different from the record.": "Мой метод изучать риффы по их поведению, а не только по нотам: Scan, Split, Isolate, Decode, Mutate, Return. В Riff Check я с его помощью нахожу то немногое, из-за чего ваш дубль звучит не как запись.",
    "What if it doesn't work out?": "А если не получится?",
    "If I can't review your video, even after a new take, you get a full refund. Changed your mind before I start? Full refund too. If I'm more than 2 business days late, you can ask for a full refund and still get the video.": "Если я не смогу разобрать видео даже после нового дубля — полный возврат. Передумали до того, как я начал, — тоже полный возврат. Если я опоздаю больше чем на 2 рабочих дня, можно попросить полный возврат и всё равно получить видео.",
    "You'll pay on a secure payment page. Full refund if I can't review your video.": "Оплата на защищённой странице. Полный возврат, если я не смогу разобрать видео.",
    'Questions': 'Вопросы',
    'Classic rock, hard rock and blues-rock. Pick a riff from the list, or send another one in the same style.': 'Классический рок, хард-рок и блюз-рок. Выберите рифф из списка или отправьте другой в том же стиле.',
    'Bands': 'Группы',
    'More classics': 'Другая классика',
    'Intro': 'Вступление',
    'Metal, jazz and other styles — classic rock only': 'Метал, джаз и другие стили — только классический рок',
    "Classic rock, hard rock and blues-rock riffs — Led Zeppelin, Deep Purple, Black Sabbath, the Rolling Stones, AC/DC, Hendrix and more. The list has the best-known ones. For another riff in this style, send a custom request: I'll check it first and tell you if I can take it. I don't review metal, jazz or classical pieces.": 'Риффы классического рока, хард-рока и блюз-рока — Led Zeppelin, Deep Purple, Black Sabbath, Rolling Stones, AC/DC, Хендрикс и другие. В списке самые известные. Если нужен другой рифф в этом стиле, отправьте запрос: я посмотрю и скажу, возьмусь ли. Метал, джаз и классику не разбираю.',
    'Classic rock only.': 'Только классический рок.',
    'Led Zeppelin, Deep Purple, Black Sabbath, the Rolling Stones, AC/DC and the rest of the classic rock and blues-rock canon.': 'Led Zeppelin, Deep Purple, Black Sabbath, Rolling Stones, AC/DC и остальная классика рока и блюз-рока.',
    'What riffs can I submit?': 'Какие риффы можно отправить?',
    "Any riff from the list — those are riffs I've played and know inside out. For something else, send a custom request: I'll check it first and tell you if I can take it.": 'Любой из списка — это риффы, которые я играл и знаю досконально. Если нужен другой, отправьте запрос: я посмотрю и скажу, возьмусь ли.',
    'Do I need professional recording equipment?': 'Нужна ли профессиональная техника для записи?',
    'No. A phone is enough. Make sure I can see both hands and hear the guitar clearly.': 'Нет, хватит телефона. Главное, чтобы были видны обе руки и хорошо слышна гитара.',
    'How long should my video be?': 'Какой длины должно быть видео?',
    'Up to 1 minute. Aim for 15–45 seconds and play the riff once or twice.': 'До 1 минуты. Обычно хватает 15–45 секунд: сыграйте рифф один или два раза.',
    'When will I receive my feedback?': 'Когда я получу разбор?',
    "Within 3 business days after your payment is confirmed and your video is accepted. You'll get an email with a private link.": 'В течение 3 рабочих дней после подтверждения оплаты и приёма видео. Придёт письмо с личной ссылкой.',
    'Is this a live guitar lesson?': 'Это живой урок?',
    "No. There's no call to schedule. You record when it suits you, and you can rewatch my response as many times as you like.": 'Нет, созваниваться не нужно. Вы записываете, когда удобно, и пересматриваете мой ответ сколько угодно.',
    'Will I receive guitar tabs?': 'Будут ли табы?',
    "No. Riff Check is feedback on how you play, not a transcription. I'll show you the fix on the guitar, slowly.": 'Нет. Riff Check — это разбор вашей игры, а не транскрипция. Я покажу исправление на гитаре, медленно.',
    'Can I submit a custom riff?': 'Можно ли отправить свой рифф?',
    'Yes. Choose "Custom riff" in the form. You won\'t pay anything until I accept it. Riffs that need a lot of study may get a different price — I\'ll tell you before you pay.': 'Да. Выберите «Свой рифф» в форме. Платить ничего не нужно, пока я не приму запрос. Если рифф требует долгого разбора, цена может быть другой — скажу до оплаты.',
    'What happens if my video cannot be reviewed?': 'Что, если по видео нельзя сделать разбор?',
    "If I can't see or hear what I need, I'll ask you for a new video before I start. If we can't make it work, you get your money back.": 'Если мне не видно или не слышно нужного, я попрошу новое видео до начала работы. Если не получится — верну деньги.',
    'Is my video private?': 'Моё видео останется приватным?',
    "Yes. Only I see it. It's never published unless you tick the separate box that allows it, and you can ask me to delete it at any time.": 'Да. Его вижу только я. Оно не публикуется без отдельной галочки, и вы можете в любой момент попросить его удалить.',
    'Questions:': 'Вопросы:',
    'Legal and social': 'Документы и соцсети',
    'Terms of Service': 'Условия использования',
    'Refund Policy': 'Возврат средств',

    // ---- landing scripts ---------------------------------------------------
    "I'm not taking new orders right now.": 'Сейчас я не принимаю новые заказы.',
    '{n} slots left': 'Осталось мест: {n}',
    '{n} slot left': 'Осталось мест: {n}',
    'this week': 'на этой неделе',
    "This week's slots are taken. Next opening: {d}.": 'Места на эту неделю заняты. Следующие — {d}.',
    'The order form could not load. Check your connection and refresh the page.': 'Форма заказа не загрузилась. Проверьте интернет и обновите страницу.',
    "This week's Riff Check slots are all taken. New slots open on {d}.": 'Все места Riff Check на эту неделю заняты. Новые откроются {d}.',
    "Leave your email and I'll tell you when you can send your riff.": 'Оставьте email — я напишу, когда можно будет отправить рифф.',
    'Notify me': 'Сообщить мне',
    "Thanks — I'll email you when a slot opens.": 'Спасибо — напишу, когда появится место.',
    "Custom riff requests are still open — they don't use a slot until I accept them.": 'Запросы на свой рифф открыты — они не занимают место, пока я их не приму.',
    'Send a custom request': 'Отправить запрос',
    'The list is being updated. Send a custom request for now.': 'Список обновляется. Пока можно отправить свой рифф.',
    'Main riff': 'Основной рифф',
    'Intro riff': 'Рифф вступления',
    'Beginner': 'Начальный',
    'Intermediate': 'Средний',
    'Advanced': 'Продвинутый',
    'Visa, Mastercard and more': 'Visa, Mastercard и другие',
    'Crypto, Tron network': 'Криптовалюта, сеть Tron',
    'Card': 'Карта',
    'Choose a riff from the list.': 'Выберите рифф из списка.',
    'Enter the artist.': 'Укажите исполнителя.',
    'Enter the song.': 'Укажите песню.',
    'Add a link to the original recording or a video.': 'Добавьте ссылку на оригинал или видео.',
    'Enter your first name.': 'Укажите имя.',
    'Enter a valid email address.': 'Укажите правильный email.',
    'Tell me a little about what is not working (at least a few words).': 'Напишите хотя бы пару слов о том, что не получается.',
    'Please confirm all three points.': 'Подтвердите все три пункта.',
    'Please confirm all three points to continue.': 'Подтвердите все три пункта, чтобы продолжить.',
    'Please check the highlighted fields.': 'Проверьте отмеченные поля.',
    'This file is {size}. The limit is {max} — trim the video to the riff or record at 1080p.': 'Файл весит {size}. Лимит {max} — обрежьте видео до риффа или снимите в 1080p.',
    "That doesn't look like a video. Please choose an MP4, MOV or WebM file.": 'Это не похоже на видео. Выберите файл MP4, MOV или WebM.',
    'checking…': 'проверка…',
    'uploading {p}%': 'загрузка {p}%',
    'checking the video…': 'проверяю видео…',
    'Uploaded and checked': 'Загружено и проверено',
    'Please keep your video to 1 minute or less — just the riff.': 'Запишите только рифф. Видео должно быть не длиннее 1 минуты.',
    'Connection problem. Check your internet and press Retry.': 'Проблема со связью. Проверьте интернет и нажмите «Повторить загрузку».',
    "Still offline. Press Retry when you're connected.": 'Связи всё ещё нет. Нажмите «Повторить загрузку», когда интернет появится.',
    'Upload failed.': 'Загрузка не удалась.',
    'The connection dropped. Press Retry — the upload continues where it stopped.': 'Связь прервалась. Нажмите «Повторить загрузку» — она продолжится с того же места.',
    'This video could not be used. Please choose another one.': 'Это видео не подходит. Выберите другое.',
    'Name': 'Имя',
    'Your note': 'Ваш комментарий',
    'Price': 'Цена',
    'Delivery': 'Срок',
    'After I review your request': 'После рассмотрения запроса',
    'Within {n} business days of payment': 'В течение {n} рабочих дней после оплаты',
    'uploaded': 'загружено',
    'Request a Riff Check': 'Отправить запрос',
    "No payment now. I'll reply by email, usually within two business days.": 'Сейчас платить не нужно. Отвечу письмом, обычно в течение двух рабочих дней.',
    'Pay {price}': 'Оплатить {price}',
    'Test mode — no money will be charged.': 'Тестовый режим — деньги не спишутся.',
    "You'll pay on a secure payment page. Your video and order are already saved.": 'Оплата на защищённой странице. Видео и заказ уже сохранены.',
    'One moment…': 'Секунду…',
    'Something went wrong. Your order is saved — try again in a moment.': 'Что-то пошло не так. Заказ сохранён — попробуйте ещё раз чуть позже.',
    'Something went wrong. Try again.': 'Что-то пошло не так. Попробуйте ещё раз.',

    // ---- server messages shown as is ---------------------------------------
    "We couldn't read this file as a video. Please upload an MP4, MOV or WebM file.": 'Не удалось прочитать файл как видео. Загрузите MP4, MOV или WebM.',
    'This file type is not supported. Please upload an MP4, MOV or WebM video.': 'Этот формат не поддерживается. Загрузите видео MP4, MOV или WebM.',
    'This file has no video track.': 'В файле нет видеодорожки.',
    'The video is too short to review.': 'Видео слишком короткое для разбора.',
    "This video has no sound. I need to hear the riff — please record with your phone's microphone on.": 'В видео нет звука. Мне нужно слышать рифф — запишите с включённым микрофоном.',
    "This video seems damaged and can't be played. Please export it again and re-upload.": 'Видео повреждено и не воспроизводится. Сохраните его заново и загрузите ещё раз.',
    'The upload is incomplete. Retry to continue.': 'Загрузка не завершена. Нажмите «Повторить загрузку».',
    'Too many requests. Please wait a minute and try again.': 'Слишком много запросов. Подождите минуту и попробуйте снова.',
    'Card payment is temporarily unavailable. Please try again in a few minutes.': 'Оплата картой временно недоступна. Попробуйте через несколько минут.',
    'The card payment page did not accept this email address. Please start a new order with another email, or pay with USDT.': 'Страница оплаты картой не приняла этот email. Оформите заказ заново с другим email или оплатите в USDT.',
    'Payments are not open yet. Please check back soon.': 'Оплата пока не открыта. Загляните чуть позже.',
    'Upload your video first.': 'Сначала загрузите видео.',
    'Order not found.': 'Заказ не найден.',

    // ---- order page ---------------------------------------------------------
    'Your Riff Check': 'Ваш Riff Check',
    'Loading your order…': 'Загружаю заказ…',
    'Order not found': 'Заказ не найден',
    'Open the link from your email to see your order.': 'Откройте ссылку из письма, чтобы увидеть заказ.',
    'Check the link in your email.': 'Проверьте ссылку в письме.',
    'Order placed': 'Заказ оформлен',
    'Payment confirmed': 'Оплата подтверждена',
    'Mike is reviewing your riff': 'Майк разбирает ваш рифф',
    'Feedback delivered': 'Разбор готов',
    'Order': 'Заказ',
    'Payment': 'Оплата',
    'confirmed': 'подтверждена',
    'Expected by': 'Срок',
    "Keep this page's link — it's how you get back to your order.": 'Сохраните ссылку на эту страницу — по ней можно вернуться к заказу.',
    'It was also sent to {email}.': 'Она также отправлена на {email}.',
    'Your Riff Check is on its way.': 'Ваш Riff Check уже в работе.',
    'Your Riff Check is in progress': 'Ваш Riff Check в работе',
    "Thanks, {name}. Your payment is confirmed and your video is with me. I'll record your personal feedback and email you when it's ready.": 'Спасибо, {name}. Оплата подтверждена, видео у меня. Я запишу личный разбор и пришлю письмо, когда он будет готов.',
    'Your payment is confirmed and your video is in my queue.': 'Оплата подтверждена, видео в очереди.',
    'Good news — I can check this riff': 'Хорошие новости — я возьмусь за этот рифф',
    'Complete your payment': 'Завершите оплату',
    "The payment didn't go through. Nothing was charged — you can try again.": 'Оплата не прошла. Деньги не списаны — можно попробовать снова.',
    'Waiting for the payment confirmation… This page updates by itself.': 'Жду подтверждения оплаты… Страница обновится сама.',
    'Your request is with me': 'Ваш запрос у меня',
    "Thanks, {name}. I'll look at your riff and reply by email, usually within two business days. You won't be charged unless you accept.": 'Спасибо, {name}. Я посмотрю рифф и отвечу письмом, обычно в течение двух рабочих дней. Без вашего согласия оплата не спишется.',
    'My question:': 'Мой вопрос:',
    'I need one thing from you': 'Мне нужно кое-что уточнить',
    'If I asked for a new video, keep it to 1 minute or less and paste a link in your answer (Google Drive, Dropbox or an unlisted YouTube video).': 'Если я попросил новое видео, запишите ролик до 1 минуты и вставьте ссылку в ответ (Google Drive, Dropbox или YouTube по ссылке).',
    'Your Riff Check is ready': 'Ваш Riff Check готов',
    "Here's your personal feedback, {name}.": 'Вот ваш личный разбор, {name}.',
    'Download the video': 'Скачать видео',
    'Send your next riff': 'Отправить следующий рифф',
    'Your video needs another try': 'Видео нужно переснять',
    'The video could not be used.': 'Видео не подошло.',
    'Please record it again and paste a link below (Google Drive, Dropbox or an unlisted YouTube video).': 'Запишите его ещё раз и вставьте ссылку ниже (Google Drive, Dropbox или YouTube по ссылке).',
    'Almost there': 'Почти готово',
    'Your video is uploaded. Finish your order on the form.': 'Видео загружено. Завершите заказ в форме.',
    'Back to the form': 'Вернуться к форме',
    'About your request': 'О вашем запросе',
    "I can't take this riff, sorry.": 'К сожалению, этот рифф я взять не могу.',
    "Nothing was charged. You're welcome to": 'Деньги не списаны. Вы можете',
    'pick a riff from my list': 'выбрать рифф из моего списка',
    'This order was refunded': 'Деньги за заказ возвращены',
    'Your payment was returned. Refunds usually reach your card within 5–10 business days.': 'Платёж возвращён. Обычно деньги приходят на карту за 5–10 рабочих дней.',
    'Test mode — no money is charged': 'Тестовый режим — деньги не списываются',
    'Your answer': 'Ваш ответ',
    'Send answer': 'Отправить ответ',
    "Sent. I'll get back to you by email.": 'Отправлено. Отвечу письмом.',
    'Could not send. Try again.': 'Не удалось отправить. Попробуйте ещё раз.',
    "This week's slots just filled up. Leave your email on the main page to hear when one opens.": 'Места на эту неделю только что закончились. Оставьте email на главной — я сообщу, когда появятся.',
    'Price:': 'Цена:',
    '(test)': '(тест)'
  };

  var q = new URLSearchParams(location.search).get('lang');
  var saved = null;
  try { saved = localStorage.getItem('rc_lang'); } catch (e) { /* private mode */ }
  var lang = (q === 'ru' || q === 'en') ? q : (saved === 'ru' ? 'ru' : 'en');
  try { if (q === 'ru' || q === 'en') localStorage.setItem('rc_lang', q); } catch (e) { /* ignore */ }

  function norm(s) { return s.replace(/\s+/g, ' ').trim(); }
  function T(s, vars) {
    var out = (lang === 'ru' && RU[s] != null) ? RU[s] : s;
    if (vars) Object.keys(vars).forEach(function (k) { out = out.split('{' + k + '}').join(vars[k]); });
    return out;
  }

  // Translates text nodes and a few attributes under root, keeping the surrounding spaces.
  function translate(root) {
    if (lang !== 'ru') return;
    var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) {
        var p = n.parentNode;
        if (!p || p.nodeName === 'SCRIPT' || p.nodeName === 'STYLE') return NodeFilter.FILTER_REJECT;
        return (p.closest && p.closest('[translate="no"]')) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
      }
    });
    var nodes = []; while (w.nextNode()) nodes.push(w.currentNode);
    nodes.forEach(function (n) {
      var k = norm(n.nodeValue);
      if (k && RU[k] != null) {
        var lead = /^\s/.test(n.nodeValue) ? ' ' : '', trail = /\s$/.test(n.nodeValue) ? ' ' : '';
        n.nodeValue = lead + RU[k] + trail;
      }
    });
    ['placeholder', 'aria-label', 'alt', 'title'].forEach(function (a) {
      (root.querySelectorAll ? root.querySelectorAll('[' + a + ']') : []).forEach(function (el) {
        var k = norm(el.getAttribute(a)); if (RU[k] != null) el.setAttribute(a, RU[k]);
      });
    });
  }

  window.RC_LANG = lang;
  window.T = T;
  window.rcTranslate = translate;

  document.documentElement.lang = lang;
  function boot() {
    translate(document.body);
    if (lang === 'ru') document.title = T(norm(document.title));
    // Language switch: a link in the header (and footer) to the other language.
    document.querySelectorAll('[data-lang-switch]').forEach(function (a) {
      var other = lang === 'ru' ? 'en' : 'ru';
      a.textContent = other === 'ru' ? 'RU' : 'EN';
      a.setAttribute('aria-label', other === 'ru' ? 'Русская версия' : 'English version');
      a.setAttribute('lang', other);
      var u = new URL(location.href); u.searchParams.set('lang', other); a.href = u.pathname + u.search + u.hash;
    });
    // Keep translating what scripts add later (riff list, messages).
    if (lang === 'ru' && window.MutationObserver) {
      new MutationObserver(function (muts) {
        muts.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) translate(n); else if (n.nodeType === 3 && n.parentNode) translate(n.parentNode); }); });
      }).observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
