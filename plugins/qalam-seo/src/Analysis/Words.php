<?php

namespace QalamSeo\Analysis;

/** Word lists for the readability checks. Arabic entries are normalised before matching. */
final class Words
{
    public const TRANSITIONS = [
        'en' => [
            'accordingly', 'additionally', 'afterward', 'afterwards', 'also', 'although', 'besides', 'because', 'but',
            'consequently', 'conversely', 'eventually', 'finally', 'first', 'firstly', 'furthermore', 'hence', 'however',
            'indeed', 'initially', 'instead', 'lastly', 'likewise', 'meanwhile', 'moreover', 'namely', 'nevertheless',
            'next', 'nonetheless', 'notably', 'otherwise', 'overall', 'regardless', 'second', 'secondly', 'similarly',
            'so', 'specifically', 'still', 'subsequently', 'then', 'therefore', 'thus', 'ultimately', 'unless',
            'whereas', 'while', 'yet', 'above all', 'after all', 'as a result', 'as well as', 'at the same time',
            'due to', 'even though', 'first of all', 'for example', 'for instance', 'in addition', 'in conclusion',
            'in contrast', 'in fact', 'in other words', 'in short', 'in summary', 'on the other hand', 'such as',
            'to sum up', 'to summarize',
        ],
        'ar' => [
            'لكن', 'إلا أن', 'غير أن', 'بل', 'بينما', 'في حين', 'رغم', 'رغم ذلك', 'على الرغم من', 'مع ذلك',
            'بالإضافة إلى', 'إضافة إلى', 'علاوة على ذلك', 'فضلا عن', 'كذلك', 'أيضا', 'كما', 'بالمثل', 'لذلك',
            'لذا', 'إذن', 'بالتالي', 'نتيجة لذلك', 'لهذا', 'لأن', 'بسبب', 'إذ', 'على سبيل المثال', 'مثلا',
            'أولا', 'ثانيا', 'ثالثا', 'أخيرا', 'ثم', 'بعد ذلك', 'قبل ذلك', 'في البداية', 'في الختام',
            'خلاصة القول', 'باختصار', 'بمعنى آخر', 'من ناحية أخرى', 'في المقابل', 'بالمقابل', 'عموما', 'خصوصا',
            'لا سيما', 'وهكذا', 'من ثم', 'في الواقع', 'بعبارة أخرى',
        ],
    ];

    public const PARTICIPLES = [
        'been', 'begun', 'beaten', 'bitten', 'born', 'bought', 'bound', 'broken', 'brought', 'built', 'caught',
        'chosen', 'cut', 'done', 'drawn', 'driven', 'eaten', 'fallen', 'felt', 'forbidden', 'forgiven', 'forgotten',
        'found', 'frozen', 'given', 'gone', 'grown', 'heard', 'held', 'hidden', 'hit', 'hurt', 'kept', 'known',
        'laid', 'led', 'left', 'lost', 'made', 'meant', 'met', 'paid', 'put', 'read', 'ridden', 'run', 'said',
        'seen', 'sent', 'set', 'shaken', 'shown', 'shut', 'sold', 'sought', 'spent', 'spoken', 'stolen', 'struck',
        'sung', 'taken', 'taught', 'thought', 'thrown', 'told', 'understood', 'woken', 'won', 'worn', 'written',
    ];
}
