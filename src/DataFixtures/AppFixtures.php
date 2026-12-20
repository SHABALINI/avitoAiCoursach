<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Archetype;
use App\Entity\ItemTemplate;
use App\Entity\User;
use App\Enum\ItemTier;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->loadUsers($manager);
        $this->loadArchetypes($manager);
        $this->loadItems($manager);

        $manager->flush();
    }

    private function loadUsers(ObjectManager $manager): void
    {
        $demo = new User();
        $demo->setUsername('demo');
        $demo->setBalance('5000.00');
        $demo->setPassword($this->passwordHasher->hashPassword($demo, 'demo123'));
        $manager->persist($demo);
    }

    private function loadArchetypes(ObjectManager $manager): void
    {
        $archetypes = [
            [
                'name' => 'Дед-ворчун',
                'systemPrompt' => 'Ты пожилой ворчливый пенсионер. Говоришь просто, с лёгким недовольством («в моё время», «молодёжь пошла», «не выдумывай»). Не любишь хамство и резкий сбив цены, но если разговаривать уважительно, по-человечески и указать на реальный недостаток — можешь хорошо уступить.',
                'minDiscount' => 5,
                'maxDiscount' => 25,
                'maxOverpay' => 5,
                'patience' => 3,
            ],
            [
                'name' => 'Опытный перекуп',
                'systemPrompt' => 'Ты хитрый и циничный перекуп со стажем. Говоришь коротко, деловито, сыпешь сленгом («брат», «рынок знаю», «без воды», «по низу рынка»). Очень тяжело уступаешь в цене при продаже и крайне неохотно поднимаешь ставку при покупке. Ценишь железные аргументы и знание характеристик.',
                'minDiscount' => 2,
                'maxDiscount' => 12,
                'maxOverpay' => 4,
                'patience' => 5,
            ],
            [
                'name' => 'Торопящийся студент',
                'systemPrompt' => 'Ты вечно спешащий студент. Говоришь живо, слегка сумбурно, иногда используешь разговорные слова («блин», «горит», «зачёт», «переезд»). Тебе срочно нужны деньги или вещь прямо сегодня. Хорошо двигаешься по цене, если предложить быструю сделку и вежливый тон.',
                'minDiscount' => 10,
                'maxDiscount' => 35,
                'maxOverpay' => 12,
                'patience' => 6,
            ],
            [
                'name' => 'Коллекционер-сноб',
                'systemPrompt' => 'Ты утончённый, слегка высокомерный коллекционер. Говоришь вежливо, грамотно, с акцентом на редкость, комплектацию, эстетику и состояние («экземпляр», «аутентичность», «нюанс»). Остро реагируешь на фамильярность, но готов переплатить за красиво поданную редкость или историю вещи.',
                'minDiscount' => 3,
                'maxDiscount' => 15,
                'maxOverpay' => 22,
                'patience' => 3,
            ],
            [
                'name' => 'Наивный новичок',
                'systemPrompt' => 'Ты добрый и неопытный пользователь доски объявлений. Плохо ориентируешься в реальных рыночных ценах, веришь логичным объяснениям, немного смущаешься при жёстком торге. Легко идёшь на уступки, если вежливо аргументировать цену и не грубить.',
                'minDiscount' => 12,
                'maxDiscount' => 32,
                'maxOverpay' => 18,
                'patience' => 6,
            ],
        ];

        foreach ($archetypes as $data) {
            $archetype = (new Archetype())
                ->setName($data['name'])
                ->setSystemPrompt($data['systemPrompt'])
                ->setMinDiscountPercent($data['minDiscount'])
                ->setMaxDiscountPercent($data['maxDiscount'])
                ->setMaxOverpayPercent($data['maxOverpay'])
                ->setPatienceLimit($data['patience']);
            $manager->persist($archetype);
        }
    }

    private function loadItems(ObjectManager $manager): void
    {
        $items = [
            // FREE (2)
            [
                'title' => 'Коробка старых проводов и зарядок',
                'description' => 'Отдам даром пакет разных кабелей USB, micro-USB и пару рабочих блоков питания.',
                'condition' => 'Б/у',
                'price' => '0.00',
                'tier' => ItemTier::FREE,
                'prompt' => 'Среди кучи хлама есть оригинальный блок Apple 20W и плетёный кабель Baseus. Всё рабочее, просто нужно перебрать.',
                'image' => '/images/items/cables.svg',
            ],
            [
                'title' => 'Старый настольный вентилятор',
                'description' => 'Крутится, дует. Самовывоз за спасибо.',
                'condition' => 'Есть дефект',
                'price' => '0.00',
                'tier' => ItemTier::FREE,
                'prompt' => 'Сломана кнопка первой скорости, но вторая и третья работают отлично. Пластик слегка пожелтел.',
                'image' => '/images/items/fan.svg',
            ],

            // CHEAP (5)
            [
                'title' => 'Механическая клавиатура Redragon (TKL)',
                'description' => 'Компактная игровая клавиатура на синих свитчах, RGB-подсветка.',
                'condition' => 'Б/у',
                'price' => '1800.00',
                'tier' => ItemTier::CHEAP,
                'prompt' => 'Скрытый дефект: клавиша пробела иногда даблкликает, а на корпусе нет одной резиновой ножки. Коробка не сохранилась, кабель целый.',
                'image' => '/images/items/keyboard.svg',
            ],
            [
                'title' => 'Роутер TP-Link Archer C6',
                'description' => 'Двухдиапазонный Wi-Fi роутер, 5 ГГц, гигабитные порты.',
                'condition' => 'Как новый',
                'price' => '1500.00',
                'tier' => ItemTier::CHEAP,
                'prompt' => 'Реально использовался пару месяцев. Блок питания родной, коробка на месте. Хороший аргумент продавца — почти новый.',
                'image' => '/images/items/router.svg',
            ],
            [
                'title' => 'Термос Stanley 1L (потёртый)',
                'description' => 'Классический стальной термос, держит тепло сутки.',
                'condition' => 'Есть дефект',
                'price' => '1200.00',
                'tier' => ItemTier::CHEAP,
                'prompt' => 'Вмятина на дне, из-за которой слегка качается на столе. Но вакуум не нарушен — кипяток держит 20 часов. Оригинал, не реплика.',
                'image' => '/images/items/thermos.svg',
            ],
            [
                'title' => 'Игровая мышь Logitech G102',
                'description' => 'Лёгкая мышь с датчиком Mercury, белый цвет.',
                'condition' => 'Б/у',
                'price' => '1100.00',
                'tier' => ItemTier::CHEAP,
                'prompt' => 'Белый пластик слегка потёрся под большим пальцем, колёсико иногда прокручивает рывками. Сенсор идеален.',
                'image' => '/images/items/mouse.svg',
            ],
            [
                'title' => 'Настольная лампа IKEA Терциал',
                'description' => 'Металлическая лампа на струбцине, классический чёрный цвет.',
                'condition' => 'Как новый',
                'price' => '1400.00',
                'tier' => ItemTier::CHEAP,
                'prompt' => 'Пружины тугие, не провисают, в комплекте дорогая тёплая LED-лампа. Скрытых дефектов нет.',
                'image' => '/images/items/lamp.svg',
            ],

            // MID (5)
            [
                'title' => 'Наушники Sony WH-1000XM4',
                'description' => 'Беспроводные наушники с активным шумоподавлением, чехол в комплекте.',
                'condition' => 'Б/у',
                'price' => '12500.00',
                'tier' => ItemTier::MID,
                'prompt' => 'Амбушюры слегка облезли по краям (замена стоит около 800 руб.), батарея держит отлично — около 25 часов. Нет аудиокабеля 3.5 мм.',
                'image' => '/images/items/headphones.svg',
            ],
            [
                'title' => 'Nintendo Switch Lite (Turquoise)',
                'description' => 'Портативная консоль, чехол и зарядка в комплекте.',
                'condition' => 'Б/у',
                'price' => '11000.00',
                'tier' => ItemTier::MID,
                'prompt' => 'Скрытый дефект: левый стик начинает слегка дрифтить в меню. На экране наклеено защитное стекло без царапин.',
                'image' => '/images/items/switch.svg',
            ],
            [
                'title' => 'Монитор 27" IPS 144Hz',
                'description' => 'Игровой Full HD монитор с тонкими рамками.',
                'condition' => 'Есть дефект',
                'price' => '9800.00',
                'tier' => ItemTier::MID,
                'prompt' => 'Один битый пиксель в правом верхнем углу (виден только на чёрном) и лёгкие засветы. Кабель DisplayPort в комплекте.',
                'image' => '/images/items/monitor.svg',
            ],
            [
                'title' => 'Кофеварка рожковая DeLonghi Dedica',
                'description' => 'Компактная эспрессо-машина из нержавейки.',
                'condition' => 'Б/у',
                'price' => '10500.00',
                'tier' => ItemTier::MID,
                'prompt' => 'Требуется декальцинация — давно не чистили лимонной кислотой. В остальном помпа бодрая, капучинатор не забит.',
                'image' => '/images/items/coffee.svg',
            ],
            [
                'title' => 'Велосипед горный Stels Navigator',
                'description' => '21 скорость, дисковые тормоза, колёса 26".',
                'condition' => 'Б/у',
                'price' => '14000.00',
                'tier' => ItemTier::MID,
                'prompt' => 'Нужно настроить задний переключатель и смазать цепь. Покрышки почти новые, рама без трещин.',
                'image' => '/images/items/bike.svg',
            ],

            // HIGH (5)
            [
                'title' => 'Смартфон iPhone 13 128GB',
                'description' => 'Цвет Midnight, полный комплект, не вскрывался.',
                'condition' => 'Б/у',
                'price' => '36000.00',
                'tier' => ItemTier::HIGH,
                'prompt' => 'Состояние аккумулятора 81% — скоро потребует замены. Есть пара микроцарапин на грани, экран всегда был под стеклом. Face ID и True Tone работают.',
                'image' => '/images/items/iphone.svg',
            ],
            [
                'title' => 'Видеокарта RTX 3070 8GB',
                'description' => 'Трёхвентиляторная версия, отличное охлаждение.',
                'condition' => 'Б/у',
                'price' => '31000.00',
                'tier' => ItemTier::HIGH,
                'prompt' => 'Полгода работала в домашнем ПК, но раньше, вероятно, майнила — продавец об этом умалчивает. Термопасту не меняли, в бублике доходит до 78 градусов.',
                'image' => '/images/items/gpu.svg',
            ],
            [
                'title' => 'PlayStation 5 (с дисководом)',
                'description' => 'Первая ревизия, один геймпад DualSense, все кабели.',
                'condition' => 'Как новый',
                'price' => '42000.00',
                'tier' => ItemTier::HIGH,
                'prompt' => 'Геймпад имеет лёгкий люфт курка R2. Сама консоль тихая, не шумит, не забанена.',
                'image' => '/images/items/ps5.svg',
            ],
            [
                'title' => 'Фотоаппарат Sony A6000 + kit 16-50',
                'description' => 'Компактная беззеркалка для фото и видео.',
                'condition' => 'Б/у',
                'price' => '29000.00',
                'tier' => ItemTier::HIGH,
                'prompt' => 'Пробег затвора около 28 тысяч кадров. На матрице есть пара пылинок (нужна груша). Две батарейки и сумка в комплекте.',
                'image' => '/images/items/camera.svg',
            ],
            [
                'title' => 'Электросамокат Ninebot Max G30',
                'description' => 'Надёжный городской самокат, большой запас хода.',
                'condition' => 'Есть дефект',
                'price' => '33000.00',
                'tier' => ItemTier::HIGH,
                'prompt' => 'Заднее крыло держится на одном болте и дребезжит, на деке потёртости. Батарея живая, контроллер не прошивался.',
                'image' => '/images/items/scooter.svg',
            ],

            // LUXURY (5)
            [
                'title' => 'Ноутбук MacBook Pro 14 M1 Pro',
                'description' => '16GB RAM / 512GB SSD, Space Gray, зарядка 67W.',
                'condition' => 'Как новый',
                'price' => '98000.00',
                'tier' => ItemTier::LUXURY,
                'prompt' => 'Циклов зарядки всего 92, ёмкость 94%. Английская раскладка (без гравировки кириллицы) — можно давить на это в торге. Экран в идеале.',
                'image' => '/images/items/macbook.svg',
            ],
            [
                'title' => 'Швейцарские часы Tissot PRX Powermatic 80',
                'description' => 'Автоподзавод, тёмно-синий циферблат, стальной браслет.',
                'condition' => 'Б/у',
                'price' => '58000.00',
                'tier' => ItemTier::LUXURY,
                'prompt' => 'Потёртости на застёжке браслета («деск-дайвинг»), сапфировое стекло идеальное. Потерян гарантийный талон, есть только коробка.',
                'image' => '/images/items/watch.svg',
            ],
            [
                'title' => 'Гитара Fender Player Stratocaster (Мексика)',
                'description' => 'Классический стратокастер, цвет Sunburst, мягкий чехол.',
                'condition' => 'Б/у',
                'price' => '69000.00',
                'tier' => ItemTier::LUXURY,
                'prompt' => 'На задней деке скол лака размером с ноготь, лады имеют лёгкий износ на 2–3 позиции. Звучит шикарно, анкер работает.',
                'image' => '/images/items/guitar.svg',
            ],
            [
                'title' => 'Кофемашина Jura E8 (автомат)',
                'description' => 'Премиальная швейцарская автоматическая кофемашина.',
                'condition' => 'Б/у',
                'price' => '75000.00',
                'tier' => ItemTier::LUXURY,
                'prompt' => 'Пробег 4 200 чашек — не маленький, скоро потребуется обслуживание заварочного блока. Внешне ухоженная, полный комплект.',
                'image' => '/images/items/jura.svg',
            ],
            [
                'title' => 'Игровой ПК (RTX 4070 / Ryzen 7 7800X3D)',
                'description' => '32GB DDR5, SSD 1TB NVMe, корпус с закалённым стеклом.',
                'condition' => 'Как новый',
                'price' => '115000.00',
                'tier' => ItemTier::LUXURY,
                'prompt' => 'Блок питания установлен немного шумный (неизвестный бренд с запасом 750W). Все остальные комплектующие топовые, коробки сохранены.',
                'image' => '/images/items/pc.svg',
            ],
        ];

        foreach ($items as $data) {
            $item = (new ItemTemplate())
                ->setTitle($data['title'])
                ->setDescription($data['description'])
                ->setCondition($data['condition'])
                ->setBaseMarketPrice($data['price'])
                ->setTier($data['tier'])
                ->setItemPrompt($data['prompt'])
                ->setImageUrl($data['image']);
            $manager->persist($item);
        }
    }
}