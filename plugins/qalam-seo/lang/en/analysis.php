<?php

return [
    'section' => 'Content analysis',
    'focus_keyphrase' => 'Focus keyphrase',
    'focus_keyphrase_help' => 'The word or phrase this post should be found for. The checks below update as you type.',
    'seo' => 'SEO',
    'readability' => 'Readability',
    'column' => 'Analysis',
    'not_analysed' => 'Not analysed yet',
    'score' => ':label: :score/100',
    'ratings' => [
        'good' => 'Good',
        'ok' => 'Needs improvement',
        'bad' => 'Poor',
        'none' => 'Not analysed',
    ],
    'checks' => [
        'keyphrase' => [
            'missing' => 'No focus keyphrase yet. Add one to see the keyphrase checks.',
        ],
        'keyphrase_title' => [
            'good' => 'The SEO title contains the keyphrase.',
            'bad' => 'The SEO title does not contain the keyphrase.',
        ],
        'keyphrase_description' => [
            'good' => 'The meta description contains the keyphrase.',
            'bad' => 'The meta description does not contain the keyphrase.',
            'empty' => 'No meta description or summary yet: write one that includes the keyphrase.',
        ],
        'keyphrase_slug' => [
            'good' => 'The slug contains the keyphrase.',
            'ok' => 'The slug contains the keyphrase\'s words, but not together.',
            'bad' => 'The slug does not contain the keyphrase.',
        ],
        'keyphrase_intro' => [
            'good' => 'The keyphrase appears in the first paragraph.',
            'ok' => 'The keyphrase\'s words appear in the first paragraph, but not together.',
            'bad' => 'The keyphrase does not appear in the first paragraph.',
            'empty' => 'There is no first paragraph yet.',
        ],
        'keyphrase_density' => [
            'good' => 'Keyphrase density is :density% (:count times), within :min–:max%.',
            'low' => 'Keyphrase density is :density% (:count times). Use it a little more (aim for :min–:max%).',
            'high' => 'Keyphrase density is :density% (:count times), above :max%. That reads as keyword stuffing.',
            'none' => 'The keyphrase does not appear in the text.',
            'empty' => 'There is no text to measure yet.',
        ],
        'keyphrase_subheading' => [
            'good' => 'The keyphrase appears in a subheading.',
            'bad' => 'None of the subheadings contains the keyphrase.',
            'none' => 'There are no subheadings yet. Add some, with the keyphrase in at least one.',
        ],
        'image_alt' => [
            'good' => 'An image\'s alt text contains the keyphrase.',
            'ok' => 'No image\'s alt text contains the keyphrase.',
            'none' => 'No images yet. Add one with the keyphrase in its alt text.',
        ],
        'keyphrase_unique' => [
            'good' => 'No other post or page uses this focus keyphrase.',
            'bad' => 'Another post or page already uses this focus keyphrase, so they compete for the same searches.',
        ],
        'title_length' => [
            'good' => 'SEO title: :chars characters (about :px of :max pixels).',
            'short' => 'The SEO title is short: :chars characters (about :px of :max pixels). Use the space for a more descriptive title.',
            'long' => 'The SEO title is :chars characters (about :px pixels). Google cuts titles wider than about :max pixels.',
            'empty' => 'There is no title yet.',
        ],
        'description_length' => [
            'good' => 'Meta description: :chars characters (about :px of :max pixels).',
            'short' => 'The meta description is short: :chars characters. Aim for at least :min.',
            'long' => 'The meta description is :chars characters (about :px pixels). Google cuts it after about :max pixels.',
            'empty' => 'No meta description or summary: search engines will pick text from the page.',
        ],
        'text' => [
            'empty' => 'There is no text to analyse yet.',
        ],
        'sentence_length' => [
            'good' => ':percent% of sentences are longer than :limit words, which is fine.',
            'ok' => ':percent% of sentences are longer than :limit words. Aim for at most 25%.',
            'bad' => ':percent% of sentences are longer than :limit words. Shorten some (aim for at most 25%).',
        ],
        'paragraph_length' => [
            'good' => 'Paragraphs are a comfortable length.',
            'ok' => ':count paragraph(s) longer than :limit words. Split them.',
            'bad' => ':count paragraph(s) longer than :limit words, some over 200. Split them.',
        ],
        'subheading_distribution' => [
            'good' => 'Subheadings break up the text well.',
            'short' => 'The text is short enough not to need subheadings.',
            'ok' => 'One section runs :words words without a subheading. Add one in it.',
            'bad' => 'One section runs :words words without a subheading. Add more subheadings.',
            'none' => 'The text is over :limit words and has no subheadings. Add some.',
        ],
        'transition_words' => [
            'good' => ':percent% of sentences contain a transition word.',
            'ok' => 'Only :percent% of sentences contain a transition word. Aim for at least 30%.',
            'bad' => 'Only :percent% of sentences contain a transition word. Use more (aim for at least 30%).',
        ],
        'passive_voice' => [
            'good' => ':percent% of sentences use the passive voice, which is fine.',
            'ok' => ':percent% of sentences use the passive voice. Aim for at most 10%.',
            'bad' => ':percent% of sentences use the passive voice. Use the active voice more (aim for at most 10%).',
        ],
        'consecutive_sentences' => [
            'good' => 'Sentences start with varied words.',
            'ok' => 'Three or more sentences in a row start with the same word (":word"). Vary them.',
            'bad' => ':count times, three or more sentences in a row start with the same word. Vary them.',
        ],
    ],
];
