<?php

namespace Database\Seeders\Demo;

/** Everything the demo writes in words: places, people, trips, chats and reviews. */
final class DemoContent
{
    /** Commons searches for the spots from spots.json. */
    public const SPOT_PHOTOS = [
        'ain-draham' => ['Forest Aïn Draham.jpg', 'Paysage de Kroumirie (Tunisie) 7.jpg', 'Troupeau de mouton - foret ain draham.jpg', 'Kroumirie.jpg'],
        'beni-mtir' => ['Lac de Beni Mtir.jpg', 'Forêt de Beni Mtir.jpg', 'Vue sue le lac de Beni Mtir.jpg', 'View of Beni Mtir dam.jpg'],
        'tabarka' => ['Tabarka Plage.jpg', 'Tabarka coast tunisia.jpg', 'Plage Tabarka sous les nuages.jpg', 'Tabarka les aiguilles.jpg'],
        'cap-serrat' => 'Cap Serrat',
        'sidi-mechreg' => ['Coucher de Soleil sur Sidi Mechreg.jpg', 'Sidi Mechreg sea.JPG', 'Sidi Mechreg trees.JPG'],
        'rass-angela' => 'Cap Angela Bizerte',
        'ichkeul' => ['Ichkeul Lake 01.jpg', 'Ichkeul Lake 03.jpg', 'Park Ichkeul landscapes.JPG', 'Shore of Ichkeul Lake 02.jpg'],
        'zaghouan' => 'Djebel Zaghouan',
        'el-haouaria' => ['El Haouaria landscape.jpg', 'Les côtes d\'el Haouaria - Cap Bon.jpg', 'The caves of el Haouaria.jpg', 'Cap Bon from El Haouaria village.JPG'],
        'jebel-chambi' => ['Djebel Chambi.jpg', 'Cloudy day over Mountain Chaambi.jpg', 'Parc national chaambi 01.jpg', 'Chambi1.JPG'],
        'jebel-serj' => ['Jebel Serj.jpg', 'Djebel Serj vue panoramique.jpg', 'Parc national de Jebel Serj 1.jpg', 'Parc national de Jebel Serj 3.jpg'],
        'tamerza' => 'Tamerza canyon',
        'douz' => 'Douz dunes',
        'ksar-ghilane' => 'Ksar Ghilane',
        'chenini' => 'Chenini Tataouine',
    ];

    public static function trails(): array
    {
        return [
            ['id' => 'zaghouan-temple-summit', 'photos' => 'Temple des Eaux Zaghouan', 'lat' => 36.393, 'lng' => 10.131, 'gov' => 'zaghouan', 'km' => 11.5, 'gain' => 820, 'min' => 330, 'difficulty' => 'hard', 'shape' => 'outAndBack', 'water' => true, 'coverage' => 'weak',
                'name' => ['ar' => 'من معبد المياه للقمّة', 'fr' => 'Du Temple des Eaux au sommet', 'en' => 'Temple of the Waters to the summit'],
                'desc' => ['ar' => 'طلعة قويّة من معبد المياه الروماني حتى قمّة جبل زغوان. الصخر يزلق كي يكون مبلول.', 'fr' => 'Montée soutenue depuis le Temple des Eaux romain jusqu’au sommet du Djebel Zaghouan. Rocher glissant par temps humide.', 'en' => 'A steady climb from the Roman Temple of the Waters to the top of Djebel Zaghouan. The rock is slippery when wet.']],
            ['id' => 'ichkeul-ridge', 'photos' => 'Ichkeul mountain lake', 'lat' => 37.163, 'lng' => 9.673, 'gov' => 'bizerte', 'km' => 8.2, 'gain' => 450, 'min' => 210, 'difficulty' => 'moderate', 'shape' => 'loop', 'water' => false, 'coverage' => 'good',
                'name' => ['ar' => 'ثنيّة جبل اشكل', 'fr' => 'Crête de l’Ichkeul', 'en' => 'Ichkeul ridge'],
                'desc' => ['ar' => 'دورة فوق البحيرة، الطيور في الشتاء والمنظر على الماء من الفوق.', 'fr' => 'Boucle au-dessus du lac, oiseaux migrateurs en hiver et vue sur l’eau tout du long.', 'en' => 'A loop above the lake, migrating birds in winter and the water in view the whole way.']],
            ['id' => 'kroumirie-forest-loop', 'photos' => 'Kroumirie forest', 'lat' => 36.760, 'lng' => 8.705, 'gov' => 'jendouba', 'km' => 9.0, 'gain' => 380, 'min' => 200, 'difficulty' => 'easy', 'shape' => 'loop', 'water' => true, 'coverage' => 'weak',
                'name' => ['ar' => 'دورة غابة خمير', 'fr' => 'Boucle de la forêt de Kroumirie', 'en' => 'Kroumirie forest loop'],
                'desc' => ['ar' => 'تحت الفرنان والبلّوط، عيون ماء على الطريق. مزيانة للمبتدئين.', 'fr' => 'Sous les chênes-lièges, des sources sur le chemin. Idéale pour débuter.', 'en' => 'Under the cork oaks, with springs along the way. A good first hike.']],
            ['id' => 'chambi-summit', 'photos' => ['Storm over mountain Chaambi 2.jpg', 'Djebel Chambi.jpg', 'Parc national chaambi 02.jpg', 'Algérie vue Djebel Chambi.jpg'], 'lat' => 35.205, 'lng' => 8.668, 'gov' => 'kasserine', 'km' => 14.0, 'gain' => 950, 'min' => 420, 'difficulty' => 'expert', 'shape' => 'outAndBack', 'water' => false, 'coverage' => 'none',
                'name' => ['ar' => 'قمّة الشعانبي', 'fr' => 'Sommet du Chambi', 'en' => 'Chambi summit'],
                'desc' => ['ar' => 'أعلى قمّة في تونس. اسأل على الوضع الأمني قبل ما تمشي، وجيب ماء برشا.', 'fr' => 'Le point culminant de la Tunisie. Renseignez-vous sur la situation sécuritaire avant de partir, et prenez beaucoup d’eau.', 'en' => 'The highest point in Tunisia. Check the security situation before you go, and carry plenty of water.']],
            ['id' => 'table-de-jugurtha', 'photos' => 'Table de Jugurtha', 'lat' => 35.745, 'lng' => 8.383, 'gov' => 'kef', 'km' => 6.5, 'gain' => 400, 'min' => 180, 'difficulty' => 'moderate', 'shape' => 'outAndBack', 'water' => false, 'coverage' => 'weak',
                'name' => ['ar' => 'مائدة يوغرطة', 'fr' => 'Table de Jugurtha', 'en' => 'Jugurtha’s Table'],
                'desc' => ['ar' => 'جبل مسطّح فوق الكاف، الدروج المنقوشة في الصخر وغروب ما يتنساش.', 'fr' => 'Une mesa au-dessus du Kef, l’escalier taillé dans la roche et un coucher de soleil inoubliable.', 'en' => 'A flat-topped mountain above Le Kef, steps cut into the rock and an unforgettable sunset.']],
            ['id' => 'haouaria-cliffs', 'photos' => ['Les côtes d\'el Haouaria - Cap Bon.jpg', 'The cap bon Tunisia cost.jpg', '20231210 158 El Haouaria.jpg', '20231210 147 El Haouaria.jpg'], 'lat' => 37.058, 'lng' => 11.040, 'gov' => 'nabeul', 'km' => 7.0, 'gain' => 250, 'min' => 160, 'difficulty' => 'easy', 'shape' => 'loop', 'water' => false, 'coverage' => 'good',
                'name' => ['ar' => 'جرف الهوارية', 'fr' => 'Falaises d’El Haouaria', 'en' => 'El Haouaria cliffs'],
                'desc' => ['ar' => 'على حاشية البحر فوق الغيران الرومانية. الريح قويّة، ردّ بالك من الحافّة.', 'fr' => 'En bord de falaise au-dessus des grottes romaines. Vent fort, restez loin du bord.', 'en' => 'Along the clifftop above the Roman caves. Strong wind: keep away from the edge.']],
            ['id' => 'mides-canyon', 'photos' => ['2025-04-01 Mides Canyon, Tozeur, Tunisia.jpg', 'Mides Canyon - Mides, Tunisia 01.jpg', 'Edge of Mides Gorge.jpg', 'Mides Canyon.jpg'], 'lat' => 34.410, 'lng' => 7.920, 'gov' => 'tozeur', 'km' => 5.0, 'gain' => 150, 'min' => 140, 'difficulty' => 'easy', 'shape' => 'loop', 'water' => false, 'coverage' => 'weak',
                'name' => ['ar' => 'وادي ميداس', 'fr' => 'Canyon de Midès', 'en' => 'Midès canyon'],
                'desc' => ['ar' => 'بين حيطان الوادي والقرية القديمة. الصيف سخون برشا، امشي الصباح بكري.', 'fr' => 'Entre les parois du canyon et le vieux village. Très chaud l’été : partez tôt.', 'en' => 'Between the canyon walls and the old village. Very hot in summer: start early.']],
            ['id' => 'serj-forest', 'photos' => ['Parc national de Jebel Serj 8.jpg', 'Parc national de Jebel Serj 6.jpg', 'Parc national de Jebel Serj 4.jpg', 'Djebel Serj vue panoramique.jpg'], 'lat' => 35.925, 'lng' => 9.535, 'gov' => 'siliana', 'km' => 10.0, 'gain' => 600, 'min' => 270, 'difficulty' => 'moderate', 'shape' => 'loop', 'water' => true, 'coverage' => 'none',
                'name' => ['ar' => 'غابة جبل السرج', 'fr' => 'Forêt du Djebel Serj', 'en' => 'Djebel Serj forest'],
                'desc' => ['ar' => 'غابة الإسفندان النادرة والمنظر على السهل. ما فمّاش ريزو.', 'fr' => 'La rare forêt d’érables et la vue sur la plaine. Pas de réseau.', 'en' => 'The rare maple forest and views over the plain. No signal.']],
            ['id' => 'dougga-countryside', 'photos' => ['Dougga Landscape.jpg', 'Théâtre de Dougga avec vue sur la campagne environnante.jpg', 'Landscape of dougga tunisia.jpg', 'Dougga - Theatre view from above.jpg'], 'lat' => 36.423, 'lng' => 9.220, 'gov' => 'beja', 'km' => 8.0, 'gain' => 220, 'min' => 180, 'difficulty' => 'easy', 'shape' => 'loop', 'water' => false, 'coverage' => 'good',
                'name' => ['ar' => 'دورة دقّة', 'fr' => 'Boucle de Dougga', 'en' => 'Dougga loop'],
                'desc' => ['ar' => 'من المسرح الروماني بين الزيتون والقمح. الربيع أحلى وقت.', 'fr' => 'Depuis le théâtre romain, entre oliviers et blés. Le printemps est la meilleure saison.', 'en' => 'From the Roman theatre through olives and wheat. Spring is the best season.']],
        ];
    }

    /** Fictional partner centres at real places; the photos are of the place. */
    public static function centres(): array
    {
        return [
            ['id' => 'pins-de-tabarka', 'photos' => ['VueCollineTabarka.JPG', 'Tabarka coast tunisia.jpg', 'Tabarka.7.jpg', 'Vue de Tabarka, 25 décembre 2014.jpg'], 'lat' => 36.945, 'lng' => 8.770, 'gov' => 'jendouba', 'phone' => '+21678670111', 'from' => 35,
                'name' => ['ar' => 'صنوبر طبرقة', 'fr' => 'Les Pins de Tabarka', 'en' => 'Tabarka Pines'],
                'desc' => ['ar' => 'مخيّم تحت الصنوبر على بعد عشر دقايق من البحر. خيام جاهزة، دوشات سخونة وعشاء على النار.', 'fr' => 'Un camp sous les pins à dix minutes de la mer. Tentes équipées, douches chaudes et dîner au feu de bois.', 'en' => 'A camp under the pines ten minutes from the sea. Ready tents, hot showers and dinner on the fire.'],
                'amenities' => ['water', 'showers', 'toilets', 'electricity', 'restaurant', 'tentRental', 'parking', 'shade', 'firePits', 'beachAccess', 'familyFriendly'],
                'activities' => ['hiking', 'swimming', 'kayak', 'stargazing'], 'months' => [4, 5, 6, 7, 8, 9, 10]],
            ['id' => 'gite-chenes-lieges', 'photos' => ['Paysage de Kroumirie (Tunisie) 1.jpg', 'Paysage de Kroumirie (Tunisie) 9.jpg', 'Paysage de Kroumirie (Tunisie) 12.jpg', 'Zone des kroumirie.jpg', 'Forest Aïn Draham.jpg'], 'lat' => 36.790, 'lng' => 8.700, 'gov' => 'jendouba', 'phone' => '+21678655222', 'from' => 45,
                'name' => ['ar' => 'دار الفرنان', 'fr' => 'Le Gîte des Chênes-Lièges', 'en' => 'Cork Oak Lodge'],
                'desc' => ['ar' => 'بيوت خشب وبلاصة للخيام وسط غابة عين دراهم. كانون في الشتاء وفطور بلدي.', 'fr' => 'Chalets en bois et emplacements de tente au cœur de la forêt d’Aïn Draham. Cheminée l’hiver et petit-déjeuner du terroir.', 'en' => 'Wooden cabins and tent pitches deep in the Ain Draham forest. A fireplace in winter and a country breakfast.'],
                'amenities' => ['water', 'showers', 'toilets', 'electricity', 'restaurant', 'kitchen', 'parking', 'campfireWood', 'drinkingWater', 'wifi', 'familyFriendly'],
                'activities' => ['hiking', 'mountainBiking', 'horseRiding', 'stargazing'], 'months' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]],
            ['id' => 'camp-de-la-source', 'photos' => 'Zaghouan mountain', 'lat' => 36.400, 'lng' => 10.120, 'gov' => 'zaghouan', 'phone' => '+21672676333', 'from' => 30,
                'name' => ['ar' => 'مخيّم العين', 'fr' => 'Le Camp de la Source', 'en' => 'Spring Camp'],
                'desc' => ['ar' => 'تحت جبل زغوان، ساعة من تونس. بلاصة للخيام، شوّاية وقعدة على النار.', 'fr' => 'Au pied du Djebel Zaghouan, à une heure de Tunis. Emplacements de tente, barbecue et veillées.', 'en' => 'At the foot of Djebel Zaghouan, an hour from Tunis. Tent pitches, barbecue and evenings round the fire.'],
                'amenities' => ['water', 'toilets', 'showers', 'parking', 'bbq', 'firePits', 'lighting', 'guard', 'prayerSpace'],
                'activities' => ['hiking', 'archery', 'stargazing', 'gamesArea'], 'months' => [3, 4, 5, 6, 9, 10, 11]],
            ['id' => 'campement-oasis-ghilane', 'photos' => ['Ksar Ghilane, Tunisia (Unsplash).jpg', 'Ksar Ghilan.jpg', 'Dune, Grand erg près de Ksar Ghilane, Tunisien, 2004.jpg', 'Ksar Ghilane (4103846788).jpg', 'Footsteps in the Sand (Unsplash).jpg'], 'lat' => 32.985, 'lng' => 9.630, 'gov' => 'kebili', 'phone' => '+21675900444', 'from' => 70,
                'name' => ['ar' => 'مخيّم واحة قصر غيلان', 'fr' => 'Campement de l’Oasis', 'en' => 'Oasis Camp'],
                'desc' => ['ar' => 'خيام بدويّة على حاشية الواحة، العين السخونة على بعد خطوات. عشاء وفطور.', 'fr' => 'Tentes berbères au bord de l’oasis, la source chaude à quelques pas. Dîner et petit-déjeuner compris.', 'en' => 'Bedouin tents on the edge of the oasis, the hot spring a few steps away. Dinner and breakfast included.'],
                'amenities' => ['water', 'showers', 'toilets', 'restaurant', 'tentRental', 'parking', 'pool', 'electricity', 'familyFriendly'],
                'activities' => ['stargazing', 'horseRiding', 'hiking'], 'months' => [1, 2, 3, 4, 5, 10, 11, 12]],
            ['id' => 'camp-cap-serrat', 'photos' => 'Cap Serrat beach', 'lat' => 37.220, 'lng' => 9.230, 'gov' => 'bizerte', 'phone' => '+21672555666', 'from' => 25,
                'name' => ['ar' => 'مخيّم كاب سرّاط', 'fr' => 'Camp Cap Serrat', 'en' => 'Cap Serrat Camp'],
                'desc' => ['ar' => 'بين الغابة والبحر، شطّ تقريباً خالي. ماء ودوش بارد، والسمك من عند الصيّادة.', 'fr' => 'Entre forêt et mer, une plage presque vide. Eau et douche froide, le poisson vient des pêcheurs.', 'en' => 'Between the forest and the sea, an almost empty beach. Water and a cold shower; the fish comes from the fishermen.'],
                'amenities' => ['water', 'showers', 'toilets', 'parking', 'shade', 'firePits', 'beachAccess', 'petsAllowed'],
                'activities' => ['swimming', 'fishing', 'kayak', 'hiking'], 'months' => [5, 6, 7, 8, 9]],
            ['id' => 'bivouac-des-dunes', 'photos' => 'Sahara Douz camel', 'lat' => 33.420, 'lng' => 9.050, 'gov' => 'kebili', 'phone' => '+21675470777', 'from' => 60,
                'name' => ['ar' => 'مبيت الكثبان', 'fr' => 'Bivouac des Dunes', 'en' => 'Dunes Bivouac'],
                'desc' => ['ar' => 'ليلة في الصحراء بعد دوز، خبز ملّة ونجوم ما تحسبهمش.', 'fr' => 'Une nuit dans le désert après Douz, pain de sable et ciel étoilé à perte de vue.', 'en' => 'A night in the desert past Douz, sand-baked bread and more stars than you can count.'],
                'amenities' => ['toilets', 'restaurant', 'tentRental', 'parking', 'firePits', 'drinkingWater'],
                'activities' => ['stargazing', 'horseRiding'], 'months' => [1, 2, 3, 4, 10, 11, 12]],
        ];
    }

    /** randomuser.me portraits picked to pass for Tunisians (the rest of the set is mostly Northern European). */
    public const WOMEN_FACES = [1, 4, 13, 15, 19, 21, 22, 24, 26, 29, 30, 33, 38, 39, 40, 41, 46, 47, 53, 56, 57, 58, 61, 63, 66, 71, 75, 76, 78, 79, 86, 87, 88, 94, 95, 98];

    public const MEN_FACES = [0, 5, 7, 11, 12, 16, 19, 20, 23, 25, 30, 31, 35, 37, 38, 39, 40, 41, 45, 47, 48, 50, 56, 58, 63, 66, 73, 76, 77, 86, 87, 95, 97, 98];

    public const MEN = ['Ahmed', 'Mohamed', 'Youssef', 'Amine', 'Skander', 'Aziz', 'Hamza', 'Wassim', 'Oussema', 'Rayen', 'Mehdi', 'Bilel', 'Karim', 'Nizar', 'Seifeddine', 'Firas', 'Hichem', 'Khalil', 'Anas', 'Ghassen', 'Malek', 'Iheb', 'Houssem', 'Walid', 'Achraf', 'Marouane', 'Slim', 'Fedi', 'Aymen', 'Zied', 'Omar', 'Taha', 'Elyes', 'Hedi', 'Sami', 'Nour', 'Rami', 'Haythem', 'Adem', 'Mootez'];

    public const WOMEN = ['Amira', 'Yasmine', 'Mariem', 'Nour', 'Ines', 'Sarra', 'Rania', 'Eya', 'Molka', 'Salma', 'Asma', 'Chaima', 'Rim', 'Hiba', 'Emna', 'Fatma', 'Olfa', 'Nesrine', 'Khouloud', 'Wiem', 'Imen', 'Sirine', 'Lina', 'Maha', 'Dorra', 'Syrine', 'Oumayma', 'Ghada', 'Hela', 'Aya', 'Takwa', 'Linda', 'Meriem', 'Nada', 'Farah', 'Rahma', 'Arij', 'Yosra', 'Cyrine', 'Jihen'];

    public const LAST = ['Trabelsi', 'Ben Salah', 'Gharbi', 'Hammami', 'Jebali', 'Ayari', 'Mejri', 'Bouazizi', 'Chaabane', 'Sassi', 'Dridi', 'Khemiri', 'Ben Ali', 'Zouari', 'Mansouri', 'Jaziri', 'Riahi', 'Belhadj', 'Ferchichi', 'Haddad', 'Ben Amor', 'Karoui', 'Baccouche', 'Mabrouk', 'Toumi', 'Laabidi', 'Hamdi', 'Oueslati', 'Kefi', 'Saidi'];

    public const HOMES = [['tunis', 'Tunis'], ['tunis', 'La Marsa'], ['ariana', 'Ariana'], ['ariana', 'Ennasr'], ['manouba', 'Manouba'], ['nabeul', 'Hammamet'], ['sousse', 'Sousse'], ['sfax', 'Sfax'], ['bizerte', 'Bizerte'], ['monastir', 'Monastir'], ['tunis', 'El Menzah'], ['tunis', 'Lac 2']];

    public const BIOS = [
        'Nhebb el jbal w el nar. Weekend kol jom3a barra.',
        'Photographe amateur, toujours partant pour une nuit sous les étoiles.',
        'نحبّ الغابة والقعدة على النار. ديما مستعدّ لخرجة.',
        'Débutante mais motivée, j’apporte le thé.',
        'Randonneur depuis 5 ans, Kroumirie dans le cœur.',
        'Ingénieur la semaine, nomade le weekend.',
        'نحبّ الصحراء والنجوم.',
        'Toujours avec ma guitare.',
        null, null, null,
    ];

    /** Camping trip templates per destination [kind:id => [title, description]]. */
    public static function campingTrips(): array
    {
        return [
            'spot:ain-draham' => ['Deux nuits sous les chênes-lièges', "Weekend en Kroumirie : rando le samedi, veillée au feu de bois, retour dimanche après le déjeuner.\nTransport depuis Tunis compris, repas du samedi soir et petit-déjeuner compris.\nPrévoyez un sac de couchage chaud : les nuits sont fraîches même en été."],
            'spot:beni-mtir' => ['Weekend au lac de Beni Mtir', "Camping au bord du lac, kayak si le temps le permet, grillades le soir.\nTente fournie pour ceux qui n’en ont pas (à demander dans le chat)."],
            'spot:cap-serrat' => ['Cap Serrat, plage sauvage', "Deux jours entre forêt et mer, baignade, poisson grillé chez les pêcheurs.\nRéseau faible sur place, on se retrouve au point de rendez-vous à l’heure."],
            'spot:sidi-mechreg' => ['Sidi Mechreg au coucher du soleil', "Nuit sur la plage face au rocher, feu de camp et guitare.\nDépart vendredi soir après le travail."],
            'spot:rass-angela' => ['Nuit au point le plus au nord de l’Afrique', "Camping à Ras Angela, lever de soleil sur la mer, balade sur les falaises.\nApportez une frontale."],
            'spot:ichkeul' => ['Ichkeul : oiseaux et étoiles', 'Nuit au pied du djebel, observation des oiseaux au lever du jour avec un guide du parc.'],
            'spot:zaghouan' => ['Nuit au sommet du Zaghouan', "Montée l’après-midi, bivouac près du sommet, lever de soleil sur toute la plaine.\nNiveau intermédiaire, 3 h de marche avec le sac."],
            'spot:el-haouaria' => ['Cap Bon, falaises et grottes', 'Camping près d’El Haouaria, visite des grottes romaines, baignade à Bir Mroua.'],
            'spot:jebel-serj' => ['Djebel Serj, la forêt d’érables', 'Weekend nature à Siliana : pas de réseau, pas de bruit. Le meilleur de l’automne.'],
            'spot:tamerza' => ['Oasis de montagne : Tamerza et Chebika', "Trois jours dans le sud-ouest : canyons, cascades et nuit sous les palmiers.\nDépart jeudi soir en bus de nuit."],
            'spot:douz' => ['Premier pas dans le Sahara', 'Douz, balade à dromadaire, nuit en bivouac dans les dunes, pain de sable au petit-déjeuner.'],
            'spot:ksar-ghilane' => ['Ksar Ghilane et la source chaude', 'Long weekend désert : 4x4, bain dans la source chaude, nuit sous les étoiles.'],
            'spot:chenini' => ['Ksour du sud : Chenini et Douiret', 'Trois jours entre villages berbères et nuit chez l’habitant.'],
            'centre:pins-de-tabarka' => ['Weekend aux Pins de Tabarka', "Deux nuits au camp des Pins : tentes équipées, douches chaudes, plage à 10 minutes.\nKayak le samedi après-midi."],
            'centre:gite-chenes-lieges' => ['Chalet et cheminée à Aïn Draham', 'Weekend cosy au Gîte : rando dans la forêt, soirée au coin du feu, petit-déjeuner du terroir.'],
            'centre:camp-de-la-source' => ['Camp de la Source, à une heure de Tunis', 'Parfait pour une première fois : emplacements prêts, barbecue, tir à l’arc et veillée.'],
            'centre:campement-oasis-ghilane' => ['Nuit berbère à Ksar Ghilane', 'Tentes berbères au campement de l’Oasis, dîner, source chaude et lever du soleil sur les dunes.'],
        ];
    }

    public static function hikes(): array
    {
        return [
            'zaghouan-temple-summit' => ['Zaghouan par le Temple des Eaux', "Rando sportive, 11 km et 800 m de dénivelé. Bonnes chaussures obligatoires.\nDéjeuner tiré du sac au sommet."],
            'ichkeul-ridge' => ['Crête de l’Ichkeul', 'Boucle de 8 km au-dessus du lac. Accessible à tous avec un peu de forme.'],
            'kroumirie-forest-loop' => ['Balade en forêt de Kroumirie', 'Rando facile de 9 km, sources et chênes-lièges. Parfaite pour une première.'],
            'chambi-summit' => ['Le toit de la Tunisie', "Sommet du Chambi, 14 km, 950 m D+. Pour randonneurs confirmés uniquement.\nAutorisation et encadrement gérés par nous."],
            'table-de-jugurtha' => ['Table de Jugurtha au coucher du soleil', 'Montée par l’escalier taillé dans la roche, coucher de soleil depuis le plateau.'],
            'haouaria-cliffs' => ['Falaises d’El Haouaria', '7 km le long des falaises du Cap Bon, pause baignade si la mer le permet.'],
            'mides-canyon' => ['Canyon de Midès', 'Boucle de 5 km dans le canyon et le vieux village. Départ à 7 h pour éviter la chaleur.'],
            'serj-forest' => ['Forêt du Djebel Serj', '10 km dans la forêt d’érables, pique-nique au belvédère.'],
            'dougga-countryside' => ['Dougga entre ruines et oliviers', 'Boucle de 8 km depuis le théâtre romain, visite du site comprise.'],
        ];
    }

    public const NOTES = [
        'Salam, on est deux, j’ai ma propre tente.', 'Bonjour ! Première fois pour moi, c’est ok ?', 'سلام، عندي كرهبة ونجّم نهزّ زوز.',
        'Hello, est-ce qu’il reste de la place ?', 'Slm, nhebb nji m3akom, nejem nkhalles ghodwa ?', 'Je peux apporter ma guitare 🙂',
        'عسلامة، فمّا بلاصة؟', 'Bonsoir, je viens avec ma sœur.', 'Salut, j’ai déjà fait le Zaghouan avec vous, partant !', null, null, null,
    ];

    /** Short chat exchanges after a request: [camper line, organiser line] pairs. */
    public const CHAT = [
        ['Bonjour, il faut apporter quoi exactement ?', 'Sac de couchage, frontale, 2 L d’eau et des chaussures fermées. On fournit le reste 👍'],
        ['Le rendez-vous c’est où exactement ?', 'Devant la station Agil de Bab Saadoun, le lien Maps est sur la fiche du voyage.'],
        ['Est-ce qu’on peut payer sur place ?', 'Oui, en espèces au départ, tu scannes mon code et c’est réglé.'],
        ['نجّم نجيب صاحبي معايا؟', 'إيه مرحبا، خلّيه يبعث طلب من التطبيق باش نشوفوه.'],
        ['Il va faire froid la nuit ?', 'Autour de 8° la nuit d’après la météo, prends une polaire en plus.'],
        ['Je suis végétarienne, c’est possible ?', 'Pas de souci, je le note pour le dîner.'],
        ['On rentre vers quelle heure dimanche ?', 'Départ du site vers 15 h, arrivée à Tunis vers 18 h.'],
        ['Y a du réseau sur place ?', 'Très faible. Préviens ta famille, et le bouton SOS de l’app marche hors ligne.'],
        ['C’est mon premier camping, un peu stressée 😅', 'Normal ! Le groupe est très sympa, tu vas adorer. On t’aide à monter la tente.'],
        ['3aychek, a3tini l’heure exacte de départ', 'Rendez-vous à 7 h 30, départ 7 h 45 pile.'],
    ];

    public const AFTER = [
        'Merci pour ce weekend, c’était top !', 'Yaatik saha 3al organisation 👏', 'شكراً برشا، خرجة ما تتنساش', 'Les photos sont trop belles, merci !',
        'On remet ça le mois prochain ?', 'Merci à tout le groupe, à la prochaine !',
    ];

    /** Organiser review texts (stars 4–5), and a few lukewarm ones (3). */
    public const ORGANISER_REVIEWS = [
        'Organisation au top, tout était prévu. On se sent en sécurité du début à la fin.',
        'Super ambiance, guide très patient avec les débutants. Je recommande les yeux fermés.',
        'تنظيم ممتاز وناس محترمين. إن شاء الله نعاودها معاكم.',
        'Ponctuel, à l’écoute, et le dîner au feu de bois était incroyable.',
        'Mon premier camping et sûrement pas le dernier. Merci pour la patience !',
        'Yaatik saha, kol chay kén mrigel. Le groupe était génial.',
        'Très bon rapport qualité-prix, transport confortable, guide qui connaît chaque sentier.',
        'Il a géré la pluie du samedi comme un chef, plan B prêt en 10 minutes.',
        'Très pro, et le briefing sécurité au départ rassure vraiment.',
        'خرجة مزيانة برشا، المنظّم يعرف شنوّة يعمل.',
        'Excellent weekend, bonne humeur garantie. On attend le prochain !',
        'Bien organisé, les horaires respectés, rien à redire.',
        'Encadrement sérieux sur le sommet, on s’est jamais sentis perdus.',
        null, null, null, null,
    ];

    public const ORGANISER_MEH = [
        'Bien dans l’ensemble mais départ avec une heure de retard.',
        'Le lieu était super, un peu trop de monde dans le groupe à mon goût.',
    ];

    public const PLACE_REVIEWS = [
        'Endroit magnifique, calme et propre. Le lever de soleil vaut le réveil.',
        'بلاصة تهبل، الطبيعة والهدوء. جيبوا معاكم غطا زايد.',
        'Pas de réseau du tout, et c’est exactement ce qu’il nous fallait.',
        'Très beau mais beaucoup de moustiques en été, prévoir un répulsif.',
        'Le ciel étoilé le plus beau que j’aie jamais vu.',
        'Eau de source sur place, très pratique.',
        'Accès un peu difficile les 2 derniers km, sinon parfait.',
        'Plage presque vide, eau turquoise. Un rêve.',
        'Il faisait froid la nuit, mais quel paysage !',
        null, null, null, null,
    ];

    public const STAY_REVIEWS = [
        'Accueil chaleureux, tentes propres et douches chaudes. On reviendra.',
        'Le dîner au feu de bois était délicieux, personnel aux petits soins.',
        'مخيّم نظيف وناسو ملاح. الفطور بنين برشا.',
        'Très bien situé, calme la nuit. Le kayak le samedi était génial.',
        'Bon rapport qualité-prix, parfait pour une première fois en famille.',
        null, null,
    ];

    public const STAY_NOTES = [
        'Bonjour, on arrive vers 17 h, c’est possible ?', 'Salam, on est 4 avec deux enfants.', 'Est-ce qu’il y a de l’électricité dans les tentes ?',
        'عسلامة، نحبّو نحجزو ليلتين.', null, null,
    ];

    public const STAY_CHAT = [
        ['On peut garer la voiture à côté ?', 'Oui, parking gardé à l’entrée du camp.'],
        ['Le dîner est à quelle heure ?', 'À partir de 20 h, sous la tente principale.'],
        ['On peut arriver plus tard, vers 21 h ?', 'Pas de souci, le gardien vous attend.'],
        ['Il faut apporter des draps ?', 'Non, tout est fourni. Prévoyez juste une serviette.'],
    ];
}
