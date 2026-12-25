<?php

namespace App\Checking;

/**
 * The words any page about a laundry may use for what there is. Extras blames every other one. So what a shop could boast of stays out,
 * however ordinary it is: detergent, hangers, bags, chairs, lockers, water, coffee, a counter.
 */
final class Vocabulary
{
    /** They may be described in any way: "a curious cat", "wedding dresses", "legendary patience". */
    public const string ANYHOW = 'washer dryer wifi fi cat feline coin '
        // What people wash, and what is on it.
        .'clothes clothing garment shirt blouse trousers pants jeans shorts legging skirt dress gown robe suit blazer jacket coat jersey sweater jumper cardigan hoodie vest uniform outfit costume overall wear sportswear swimwear workwear nightwear underwear pyjamas '
        .'sock stocking hat cap glove scarf scarves shawl tie apron baju kurung kebaya saree sari sarong batik tudung collar cuff sleeve pleat pocket button zip seam bedding linen blanket duvet comforter quilt pillowcase curtain tablecloth napkin '
        .'fabric cloth silk wool cotton leather satin velvet denim canvas white colour color stain dirt mud dust sweat grass grease spill crease wrinkle lint fluff hair fur sand smell '
        // When, and in what weather.
        .'moment time timing date schedule day weekday weekend holiday week month year season morning noon afternoon evening midnight dawn dusk today tonight tomorrow weather rain shine sun breeze puddle heat warmth air '
        // Who comes.
        .'people person customer guest visitor resident student player family household couple parent mother father wife husband son daughter brother sister child children kid baby girl boy friend housemate neighbour neighbor colleague crowd queue '
        .'somebody someone everybody everyone anybody anyone '
        // What a page says about all that.
        .'thing everything something anything way kind type sort manner lot plenty bit handful bunch heap pile mountain mix total amount difference limit exception reason question answer story tale fact detail idea plan rule promise secret trick joke word motto theory '
        .'thought opinion news hint excuse mystery mission memory tradition chance luck habit hobby talent skill style taste smile laugh fun joy pride pleasure relief patience peace mind hope wish dream love interest effort worry stress hassle fuss bother trouble '
        .'problem issue mess emergency surprise snag remedy entertainment chore task job lifting need routine life lifestyle world experience atmosphere environment vibe mood feeling comfort ease freedom quality speed pace rhythm efficiency flexibility reliability '
        .'cleanliness satisfaction companionship company welcome result success advantage benefit visit trip journey arrival walk stay wait look try nap step start finish end beginning rest view sound noise silence lighting interior layout design '
        .'head face hand eye ear nose paw tail whisker foot feet heart';

    /** Ordinary as well, but with a strange word in front they are something new: "wheelchair access", "snack options", "paper towels". */
    public const string THINGS = 'shop store laundromat launderette place spot location address branch outlet building facility amenities home house door entrance window floor wall roof side street road town neighbourhood neighborhood community car park bay shade shelter '
        .'drum slot load cycle spin size capacity equipment appliance unit item piece pair set part towel sheet cover mat pillow cushion carpet rug scent payment price pricing rate cost fee value money ringgit sen internet connection connectivity '
        .'access option choice range variety selection number list name method solution help attention break stop opening closing info information school office sport man men woman women yes plus';

    /** How a page may describe them. Only these may stand right before "cleaning", "service" or "corner": blankets are ordinary, "blanket cleaning" is something new. */
    public const string KINDS = 'laundry clothes clothing garment wash washing washed dry drying dried tumble rinse clean cleaning cleaned care service self operated automatic machine area room corner space parking bed '
        .'kg kilo kilogram minute min hour night one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty thirty forty fifty sixty dozen hundred first second third next last twice half single '
        .'double multiple several many more most few only enough full empty whole entire complete main major same similar different other else such extra additional special separate dedicated optional big bigger biggest large larger largest king queen sized small smaller '
        .'smallest little medium middle tiny huge giant massive modest wide high low long longer short shorter heavy heavier light lighter bulky free paid complimentary cheap cheaper fair fixed budget good great better best nice fine excellent amazing fantastic ideal '
        .'favourite favorite unique super very well new old fashioned quick quicker fast faster swift rapid speedy lightning slow prompt easy easier simple smooth handy practical straightforward clear plain normal ordinary usual average typical regular standard basic '
        .'common proper thorough steady sturdy trusty strong warm warmer hot cold cool fresh crisp soft gentle delicate fluffy snug sunny bright lit airy sparkling honest neat tidy calm quiet peak loud busy relaxing pleasant inviting welcoming comfy roomy ample safe '
        .'local nearby own personal open closed ready right early earlier late later extended lasting located situated waiting round clock wet dirty muddy';

    public const string SHOES = 'shoe sneaker trainer boot sandal slipper heel';

    /** Words like that for a service, where the shop has it. */
    public const array SERVICES = [
        'wash-and-fold' => 'fold folding folded drop helper', 'ironing' => 'iron ironing ironed press pressing pressed helper', 'shoe-wash' => self::SHOES.' lace helper',
        'pickup' => 'pickup collection deliver delivery driver driving van home doorstep helper', 'dry-cleaning' => 'helper',
    ];
}
