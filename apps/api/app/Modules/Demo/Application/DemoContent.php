<?php

declare(strict_types=1);

namespace App\Modules\Demo\Application;

/**
 * The fictional Dhaka Roasters story in English and Bangla (D-235). People's names stay the same in
 * both; everything they write, and everything the brand writes, is in the visitor's language.
 * Every name, message and number here is invented.
 */
final class DemoContent
{
    public function __construct(private readonly string $locale) {}

    private function bn(): bool
    {
        return $this->locale === 'bn';
    }

    /** @return array{roasters: string, padma: string} */
    public function brandDescriptions(): array
    {
        return $this->bn() ? [
            'roasters' => 'গুলশানে ছোট ব্যাচে রোস্ট করা স্পেশালটি কফি, গুলশান ও ধানমন্ডিতে আমাদের ক্যাফে।',
            'padma' => 'নারায়ণগঞ্জের হাতে বোনা জামদানি ও সুতি শাড়ি।',
        ] : [
            'roasters' => 'Specialty coffee roasted in small batches in Gulshan, with cafés in Gulshan and Dhanmondi.',
            'padma' => 'Handwoven jamdani and cotton sarees from Narayanganj.',
        ];
    }

    /**
     * [title, text, day offset from today, local time, accounts (both|page|profile), state].
     *
     * @return list<array{0: string, 1: string, 2: int, 3: string, 4: string, 5: string}>
     */
    public function posts(): array
    {
        return $this->bn() ? [
            ['শীতের ব্লেন্ড এসে গেছে', 'আমাদের শীতের ব্লেন্ড এসে গেছে: সিলেটের বিন, গুড় আর কমলার খোসার স্বাদ। আজ থেকে দুই ক্যাফেতেই।', -9, '10:00', 'both', 'published'],
            ['রোস্টের পেছনের গল্প', 'প্রতিটি ব্যাচ মঙ্গলবার রোস্ট হয়, বৃহস্পতিবার আপনার কাপে। মাঝখানে কী হয়, দেখুন।', -6, '18:30', 'page', 'published'],
            ['ধানমন্ডির নতুন সময়', 'এই সপ্তাহ থেকে আমাদের ধানমন্ডি ক্যাফে খুলছে সকাল ৭:৩০-এ, যাতে জ্যামের আগেই কফি তৈরি থাকে।', -3, '08:00', 'both', 'published'],
            ['কোল্ড ব্রু ফিরে এসেছে', 'কোল্ড ব্রু আবার মেনুতে: ১৮ ঘণ্টা ভিজিয়ে রাখা, বরফসহ পরিবেশন। গুলশান ও ধানমন্ডিতে।', -1, '15:00', 'profile', 'published'],
            ['সপ্তাহান্তের পোর-ওভার ক্লাস', 'বাড়িতে নিখুঁত পোর-ওভার বানানো শিখুন। শনিবার সকাল ১১টা, আমাদের গুলশান ক্যাফেতে। মাত্র দশটি আসন।', 1, '11:00', 'both', 'scheduled'],
            ['সপ্তাহের গ্রাহক', 'পরিচিত হোন নুসরাতের সাথে, যিনি দুই বছর ধরে প্রতিদিন সকালে একই ফ্ল্যাট হোয়াইট নেন। ধন্যবাদ, নুসরাত!', 3, '12:30', 'profile', 'scheduled'],
            ['সিঙ্গেল অরিজিন: বান্দরবান', 'বান্দরবানের পাহাড় থেকে নতুন সিঙ্গেল অরিজিন: উজ্জ্বল, ফুলেল আর হালকা রোস্ট। সীমিত সংখ্যক ব্যাগ।', 6, '10:00', 'page', 'scheduled'],
            ['উৎসবের উপহার বাক্স', 'উৎসবের উপহার বাক্স: দুই ব্যাগ বিন, একটি সিরামিক কাপ আর হাতে লেখা চিঠি। দোকানে অর্ডার করুন।', 9, '17:00', 'both', 'scheduled'],
            ['ফেব্রুয়ারির মেনুর ঝলক', 'আগামী মাসের মেনুর প্রথম ঝলক। কোন পানীয়টি ফিরিয়ে আনব, জানান।', 14, '19:00', 'page', 'draft'],
        ] : [
            ['Winter blend launch', 'Our winter blend is here: Sylhet-grown beans with notes of jaggery and orange peel. In both cafés from today.', -9, '10:00', 'both', 'published'],
            ['Behind the roast', 'Every batch is roasted on Tuesday and in your cup by Thursday. Here is what happens in between.', -6, '18:30', 'page', 'published'],
            ['Dhanmondi opening hours', 'From this week our Dhanmondi café opens at 7:30 am, so your coffee is ready before the traffic is.', -3, '08:00', 'both', 'published'],
            ['Cold brew is back', 'Cold brew is back on the menu: steeped for 18 hours, served over ice. Gulshan and Dhanmondi.', -1, '15:00', 'profile', 'published'],
            ['Weekend pour-over class', 'Learn to brew a perfect pour-over at home. Saturday 11 am at our Gulshan café. Ten seats only.', 1, '11:00', 'both', 'scheduled'],
            ['Customer of the week', 'Meet Nusrat, who has ordered the same flat white every morning for two years. Thank you, Nusrat!', 3, '12:30', 'profile', 'scheduled'],
            ['Single origin: Bandarban', 'New single origin from the hills of Bandarban: bright, floral and roasted light. Limited bags.', 6, '10:00', 'page', 'scheduled'],
            ['Holiday gift boxes', 'Gift boxes for the holidays: two bags of beans, a ceramic cup and a handwritten note. Order in store.', 9, '17:00', 'both', 'scheduled'],
            ['February menu preview', 'A first look at next month\'s menu. Tell us which drink you want to see back.', 14, '19:00', 'page', 'draft'],
        ];
    }

    /**
     * [author, handle, post excerpt, messages [direction, author, body, minutes ago], status, unread].
     *
     * @return list<array{0: string, 1: string, 2: string, 3: non-empty-list<array{0: string, 1: string, 2: string, 3: int}>, 4: string, 5: bool}>
     */
    public function threads(): array
    {
        $brand = $this->bn() ? 'ঢাকা রোস্টার্স' : 'Dhaka Roasters';

        return $this->bn() ? [
            ['Tanvir Ahmed', 'tanvir.a', 'কোল্ড ব্রু আবার মেনুতে…', [['in', 'Tanvir Ahmed', 'গুলশান শাখাতেও কি কোল্ড ব্রু পাওয়া যাচ্ছে, নাকি শুধু ধানমন্ডিতে?', 42]], 'open', true],
            ['Farhana Islam', 'farhana.islam', 'সপ্তাহান্তের পোর-ওভার ক্লাস…', [['in', 'Farhana Islam', 'শনিবারের ক্লাসে দুটি আসন বুক করা যাবে? আমার বোনও আসতে চায়।', 95]], 'open', true],
            ['Rafiq Hasan', 'rafiq_h', 'শীতের ব্লেন্ড এসে গেছে…', [
                ['in', 'Rafiq Hasan', 'শীতের ব্লেন্ড কি আস্ত বিন হিসেবে বিক্রি করেন? আমি বাসায় গুঁড়া করি।', 60 * 26],
                ['out', $brand, 'হ্যাঁ: দুই ক্যাফেতেই ২৫০ ও ৫০০ গ্রামের আস্ত বিনের ব্যাগ আছে। চাইলে আমরা গুঁড়া করেও দিতে পারি।', 60 * 25],
                ['in', 'Rafiq Hasan', 'চমৎকার, এই সপ্তাহান্তে একটা ৫০০ গ্রামের ব্যাগ নেব। ধন্যবাদ!', 60 * 24],
            ], 'done', false],
            ['Sadia Rahman', 'sadia.r', 'ধানমন্ডির নতুন সময়…', [['in', 'Sadia Rahman', 'আগে খোলার সময়টা দারুণ! গুলশান ক্যাফেও কি আগে খুলবে?', 60 * 5]], 'open', false],
        ] : [
            ['Tanvir Ahmed', 'tanvir.a', 'Cold brew is back on the menu…', [['in', 'Tanvir Ahmed', 'Is the cold brew available at the Gulshan branch too, or only Dhanmondi?', 42]], 'open', true],
            ['Farhana Islam', 'farhana.islam', 'Weekend pour-over class…', [['in', 'Farhana Islam', 'Can I book two seats for the Saturday class? My sister wants to come.', 95]], 'open', true],
            ['Rafiq Hasan', 'rafiq_h', 'Winter blend launch…', [
                ['in', 'Rafiq Hasan', 'Do you sell the winter blend as whole beans? I grind at home.', 60 * 26],
                ['out', $brand, 'We do: 250 g and 500 g bags of whole beans in both cafés. We can grind them for you too.', 60 * 25],
                ['in', 'Rafiq Hasan', 'Perfect, I will pick up a 500 g bag this weekend. Thanks!', 60 * 24],
            ], 'done', false],
            ['Sadia Rahman', 'sadia.r', 'Dhanmondi opening hours…', [['in', 'Sadia Rahman', 'Love the earlier opening time! Will the Gulshan café open early as well?', 60 * 5]], 'open', false],
        ];
    }

    /**
     * Timeline summaries for each contact, keyed by name: [type, source, summary, hours ago].
     *
     * @return array<string, list<array{0: string, 1: string, 2: string, 3: int}>>
     */
    public function timelines(): array
    {
        return $this->bn() ? [
            'Nusrat Jahan' => [
                ['form_submitted', 'website', 'ওয়েবসাইটে নিউজলেটারে সাইন আপ করেছেন', 24 * 40],
                ['whatsapp_message', 'whatsapp', 'মাসিক বিন সাবস্ক্রিপশনের কথা জিজ্ঞেস করেছেন', 24 * 3],
                ['note', 'manual', 'গুলশানের নিয়মিত গ্রাহক। অফিস ক্যাটারিংয়ে আগ্রহী।', 20],
            ],
            'Tanvir Ahmed' => [['note', 'manual', 'কোল্ড ব্রু পোস্টে গুলশানের কথা জিজ্ঞেস করে কমেন্ট করেছেন', 1]],
            'Farhana Islam' => [
                ['form_submitted', 'website', '৩০ জনের অফিস অর্ডারের দাম জানতে চেয়েছেন', 24 * 6],
                ['call', 'manual', 'কল: বনানী অফিসে সাপ্তাহিক ডেলিভারি চান, প্রস্তাব পাঠানো হচ্ছে', 24 * 2],
            ],
            'Rafiq Hasan' => [['note', 'manual', 'আস্ত বিন কেনেন; শীতের ব্লেন্ড পছন্দ করেন', 24]],
        ] : [
            'Nusrat Jahan' => [
                ['form_submitted', 'website', 'Signed up for the newsletter on the website', 24 * 40],
                ['whatsapp_message', 'whatsapp', 'Asked about a monthly beans subscription', 24 * 3],
                ['note', 'manual', 'Regular at Gulshan. Interested in office catering.', 20],
            ],
            'Tanvir Ahmed' => [['note', 'manual', 'Commented on the cold brew post asking about Gulshan', 1]],
            'Farhana Islam' => [
                ['form_submitted', 'website', 'Asked for a quote for a 30-person office order', 24 * 6],
                ['call', 'manual', 'Call: wants weekly delivery to Banani office, sending a proposal', 24 * 2],
            ],
            'Rafiq Hasan' => [['note', 'manual', 'Buys whole beans; prefers the winter blend', 24]],
        ];
    }

    /** @return array{banani: string, gulshan: string} */
    public function dealTitles(): array
    {
        return $this->bn()
            ? ['banani' => 'বনানী অফিস: সাপ্তাহিক কফি ডেলিভারি', 'gulshan' => 'গুলশান অফিস ক্যাটারিং ট্রায়াল']
            : ['banani' => 'Banani office: weekly coffee delivery', 'gulshan' => 'Gulshan office catering trial'];
    }

    public function newsSource(): string
    {
        return $this->bn() ? 'ঢাকা ক্যাফে জার্নাল' : 'Dhaka Café Journal';
    }

    /**
     * [title, text, hours ago, topics].
     *
     * @return list<array{0: string, 1: string, 2: int, 3: list<string>}>
     */
    public function stories(): array
    {
        return $this->bn() ? [
            ['গুলশান ও বনানীতে স্পেশালটি কফি শপ দ্বিগুণ', 'গুলশান অ্যাভিনিউয়ে খোলা নতুন ক্যাফেগুলো ঘুরে দেখা, আর কেন মালিকেরা সিঙ্গেল অরিজিন বিনে বাজি ধরছেন।', 3, ['ক্যাফে']],
            ['রপ্তানির জন্য হালকা রোস্ট চেষ্টা করছেন বান্দরবানের চাষিরা', 'পাহাড়ি চাষিরা ঢাকার রোস্টারদের সাথে এমন হালকা রোস্টে কাজ করছেন, যাতে বিনের ফুলেল স্বাদ ফুটে ওঠে।', 9, ['উৎস']],
            ['শীতের মেনু: এই মৌসুমে ঢাকার ক্যাফেগুলো কী দিচ্ছে', 'গুড়ের লাটে, খেজুরের সিরাপ আর মশলাদার কোল্ড ব্রু এ বছরের শীতের বিশেষ তালিকায় এগিয়ে।', 27, ['মেনু']],
            ['বাংলাদেশি সরবরাহকারীদের কাছে কম্পোস্টযোগ্য কাপ', 'নারায়ণগঞ্জের দুটি প্যাকেজিং প্রতিষ্ঠান এখন ছোট ক্যাফের সাধ্যের দামে উদ্ভিদভিত্তিক কাপ বানাচ্ছে।', 52, ['প্যাকেজিং']],
            ['ক্যাফেগুলো কেন অর্ডার হোয়াটসঅ্যাপে নিচ্ছে', 'মালিকেরা বলছেন, গ্রাহকেরা কলের চেয়ে মেসেজ পছন্দ করেন, আর আগাম অর্ডারে সকালের লাইন কমে।', 75, ['ব্যবসা']],
            ['ফেব্রুয়ারিতে বারিস্তা চ্যাম্পিয়নশিপের বাছাই পর্ব', 'মার্চে জাতীয় ফাইনালের আগে ঢাকা, চট্টগ্রাম ও সিলেটে আঞ্চলিক বাছাই হবে।', 120, ['ইভেন্ট']],
        ] : [
            ['Specialty coffee shops double in Gulshan and Banani', 'A walk through the new cafés opening along Gulshan Avenue, and why their owners are betting on single-origin beans.', 3, ['Cafés']],
            ['Bandarban growers try lighter roasts for export', 'Hill farmers are working with Dhaka roasters on lighter profiles that bring out the beans\' floral notes.', 9, ['Sourcing']],
            ['Winter menus: what Dhaka cafés are serving this season', 'Jaggery lattes, date syrups and spiced cold brew lead this year\'s winter specials.', 27, ['Menus']],
            ['Compostable cups reach Bangladeshi suppliers', 'Two Narayanganj packaging firms now make plant-based cups at prices small cafés can manage.', 52, ['Packaging']],
            ['Why cafés are moving their orders to WhatsApp', 'Owners say customers prefer messaging to calling, and pre-orders cut morning queues.', 75, ['Business']],
            ['Barista championship heats announced for February', 'Regional heats run in Dhaka, Chattogram and Sylhet before the national final in March.', 120, ['Events']],
        ];
    }
}
