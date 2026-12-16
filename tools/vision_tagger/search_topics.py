"""Search terms only. Each row is a set of alternatives, not a list of co-occurring tags."""

# Visual properties don't need an object category to be present.
PHOTO_GROUPS = {
    "genre": """
        streetPhotography reportage documentaryPhotography stillLife fashionPhotography
        conceptualPhotography productPhotography foodPhotography sportsPhotography
        architecturalPhotography wildlifePhotography underwaterPhotography astrophotography
        concertPhotography weddingPhotography studioPhotography travelPhotography fineArtPhotography
    """,
    "composition": """
        minimalism symmetry asymmetry leadingLines negativeSpace frameWithinFrame repeatingPattern
        diagonalComposition radialSymmetry vanishingPoint centeredComposition ruleOfThirds
        layeredComposition foregroundFraming diagonalLines curvedLines geometricComposition
    """,
    "lighting": """
        goldenHour blueHour hardLight softLight neonLight candlelight rimLight sideLighting
        windowLight dappledLight sunbeams highKey lowKey splitLighting chiaroscuro
        studioLighting streetLighting reflectedLight naturalLight flashPhotography
    """,
    "colorPalette": """
        pastelColors warmTones coolTones highContrast lowContrast monochrome sepia
        mutedColors vividColors complementaryColors earthTones duotone selectiveColor
        redTones blueTones greenTones purpleTones orangeTones yellowTones pinkTones
    """,
    "perspective": """
        overheadView lowAngle highAngle groundLevel eyeLevel firstPersonView birdsEyeView
        tiltedHorizon wormsEyeView isometricView overTheShoulder wideAngle fisheye
    """,
    "portraitStyle": """
        profilePortrait frontFacingPortrait groupPortrait fullLengthPortrait studioPortrait
        candidPortrait environmentalPortrait familyPortrait selfPortrait headshot
        threeQuarterPortrait closeUpPortrait selfie mirrorSelfie
    """,
    "atmosphere": """
        moody dramatic cozy mysterious romantic serene dreamy eerie festive tranquil
        nostalgic ethereal gloomy surreal melancholy
    """,
    "cameraTechnique": """
        panningMotion zoomBurst lightPainting multipleExposure shallowDepthOfField
        deepFocus tiltShift softFocus intentionalCameraMovement freezeMotion slowShutter
        infraredPhotography crossProcessing analogFilm filmGrain vignette splitFocus
    """,
    "opticalPhenomenon": """
        mirage solarHalo lunarHalo refraction diffraction prism rainbowFlare caustics
        lightPillars sunDog sunStar brockenSpectre iridescentClouds
    """,
    "abstraction": """
        abstractShapes geometricShapes spiral concentricCircles parallelLines zigzag
        gridPattern stripes polkaDots fractal tessellation checkerboard honeycombPattern
        curves wavePattern triangles rectangles circles
    """,
}

# Each topic has its own broad visual prompt and a set of finer search tags.
SEARCH_GROUPS = {
    # People and everyday life
    "facialExpression": """
        smile laughter crying tears frown surprise thoughtfulExpression closedEyes wink
        openMouth grin yawn pout raisedEyebrows tongueOut grimace seriousExpression
    """,
    "socialInteraction": """
        family couple friends parentAndChild siblings grandparents hug kiss holdingHands
        handshake highFive groupConversation gathering reunion familyDinner groupHug
    """,
    "occupation": """
        doctor nurse chef photographer painter carpenter builder vendor waiter hairdresser
        firefighter paramedic mechanic electrician farmer gardener baker barista potter
        tailor driver pilot streetArtist dancer teacher scientist fisherman beekeeper
    """,
    "dailyActivity": """
        reading walking talking cooking writing sitting standing eating drinking sleeping
        running drawing shopping waiting workingAtDesk usingPhone takingPictures
        pushingStroller carryingBags feedingBirds walkingDog waving pointing
    """,
    "education": """
        school university lectureHall classroom students chalkboard whiteboard textbook
        schoolDesk schoolUniform lecture graduationCap campus schoolBus kindergarten
        schoolyard schoolSupplies microscopeSlide
    """,
    "healthcare": """
        hospital clinic laboratory stethoscope wheelchair crutches medicalMask scrubs
        hospitalBed operatingRoom dentalChair pharmacy medicalEquipment xRayImage bandage
    """,
    "science": """
        microscope telescope observatory experiment laboratoryGlassware laboratoryTubes
        petriDish scientificInstrument planetarium spaceStation satellite rocketLaunch
        radioTelescope chemistryLab windTunnel
    """,
    "domesticLife": """
        washingDishes laundry ironing cleaning vacuuming sweeping washingMachine
        clothesline laundryBasket makingBed wateringPlants dishRack mealPreparation
        groceryBags choppingVegetables baking
    """,
    "boardGames": """
        chess chessboard playingCards backgammon checkers dominoes dice jigsawPuzzle
        mahjong goBoard poker roulette boardGamePieces tabletopGame
    """,
    "childhood": """
        sandbox swingSet slide climbingFrame trampoline hopscotch bubbles balloons
        rockingHorse dollhouse buildingToys spinningTop babyCarriage rockingChair
    """,
    "ceremony": """
        prayer pilgrimage religiousProcession baptism weddingCeremony incense
        candleLighting altar religiousRitual ceremonialDress worship ceremonyFlowers
        weddingRings weddingBouquet bride groom
    """,
    "publicEvent": """
        rally demonstration conference lectureStage pressConference publicSpeech
        exhibition tradeShow audience spectators finishLine awardCeremony podium
        grandstand marchingBand flagRaising
    """,
    # Objects and materials
    "handicrafts": """
        blacksmithing woodCarving weaving spinningWheel loom knitting crochet sewing
        potteryWheel glassblowing leatherwork stoneCarving basketWeaving metalwork
        jewelryMaking fabricDyeing handPainting woodworking
    """,
    "jewelry": """
        necklace earrings bracelet wristwatch brooch pendant ring gemstone beads
        goldChain pearlNecklace cufflinks pocketWatch anklet tiara
    """,
    "cosmetics": """
        lipstick makeupBrush perfume nailPolish eyeliner mascara powderCompact
        eyeshadow lotion soap shampoo shavingBrush hairbrush makeupPalette
    """,
    "tableware": """
        plate bowl cup mug teapot kettle wineGlass spoon fork knife chopsticks
        saucer tray pitcher glassBottle saltShaker napkin tableSetting cutlery
    """,
    "kitchenware": """
        fryingPan saucepan cookingPot cuttingBoard rollingPin whisk ladle grater
        colander spatula oven stove toaster blender coffeeMachine refrigerator
    """,
    "accessories": """
        handbag backpack wallet umbrella belt necktie bowTie gloves hairClip shawl
        suitcase briefcase parasol purse binoculars keychain fanHandheld
    """,
    "handTools": """
        hammer nails screwdriver wrench pliers saw handDrill chisel vise clamp
        tapeMeasure shovel rake wheelbarrow paintbrush ladder toolbox workbench
    """,
    "stationery": """
        pen pencil notebook envelope postcard postageStamp paperClip scissors
        eraser ruler fountainPen typewriter inkwell sketchbook calendar stickyNotes
    """,
    "photographyEquipment": """
        cameraLens tripod viewfinder filmCamera digitalCamera instantCamera lensCap
        flashUnit lightStand softbox reflector cameraBag filmRoll contactSheet
        photoAlbum darkroom
    """,
    "material": """
        wood metal glass stone fabric concrete brick marble granite limestone
        sandstone basalt copper brass steel aluminum ceramic porcelain clay leather
        wool silk cotton linen paper plastic rubber bambooPanel cork gold silver
    """,
    "texture": """
        rust crackedPaint treeBark sandRipples waterSurface woodGrain peelingPaint
        crackedEarth cobblestones brickwork brushedMetal wovenFabric raindropsOnGlass
        condensation bubblesInIce mossyStone weatheredWood gravel fishScales feathers
        animalFur veinedLeaf crackedGlass corrugatedMetal flakingPlaster
    """,
    # Cities, history, travel
    "architecturalStyle": """
        artNouveau artDeco gothicArchitecture baroqueArchitecture brutalism
        constructivism neoclassicalArchitecture romanesqueArchitecture renaissanceArchitecture
        modernistArchitecture contemporaryArchitecture sovietArchitecture byzantineArchitecture
        islamicArchitecture ottomanArchitecture bauhaus timberFraming victorianArchitecture
        industrialArchitecture vernacularArchitecture postmodernArchitecture
    """,
    "residentialArchitecture": """
        apartmentBlock panelHousing sovietHousing khrushchyovka towerBlock terracedHouse
        townhouse detachedHouse villa bungalow farmhouse logCabin woodenHouse stoneHouse
        courtyardHouse highRiseApartment housingEstate
    """,
    "urbanDetail": """
        shopWindow storefront neonSign streetSign houseNumber streetArt drainpipe
        balconyRailing entranceHall doorKnocker windowShutters awning canopy
        streetClock mailBox fireHydrant manholeCover bollard pavingStones utilityPole
        overheadWires trafficMirror pedestrianLight parkingMeter airConditioner
    """,
    "streetLife": """
        streetVendor pedestrians sidewalkCafe busker rushHour outdoorDining queue
        streetMusician outdoorSeating newspaperStand coffeeStand openAirMarket
        streetBarber cafeTerrace marketStall crowdedStreet
    """,
    "abandonedPlace": """
        derelictHouse abandonedFactory ghostTown collapsedRoof brokenWindows
        crumblingWall emptyBuilding abandonedCar overgrownBuilding derelictTrain
        abandonedAmusementPark abandonedChurch desertedVillage urbanDecay
    """,
    "construction": """
        scaffolding restoration unfinishedBuilding demolition constructionWorker
        buildingFoundation concreteMixer towerCrane roadworks steelFrame timberFrame
        renovation protectiveHelmet constructionFence bricklaying
    """,
    "coastalInfrastructure": """
        mooringLines jetty breakwater buoy fishingNets fishingPier dockyard quay
        mooringPost lifebuoy seawall harborCrane floatingDock fishingPort seaBridge
        waterfrontPromenade boatRamp beachHut
    """,
    "roadInfrastructure": """
        highway motorwayInterchange overpass underpass roundabout trafficLights
        roadMarkings hairpinBend mountainRoad windingRoad dirtRoad countryRoad
        cobblestoneStreet footpath cycleLane parkingLot gasStation tollBooth
    """,
    "railway": """
        steamLocomotive electricLocomotive freightTrain passengerTrain trainPlatform
        railwayBridge railwayTunnel levelCrossing railwaySignal freightWagon railYard
        monorail highSpeedTrain railwayCarriage metroStation escalator
    """,
    "bridgeDesign": """
        suspensionBridge archBridge cableStayedBridge footbridge woodenBridge
        stoneBridge coveredBridge drawbridge ropeBridge viaduct steelBridge
    """,
    "parkland": """
        botanicalGarden roseGarden japaneseGarden formalGarden urbanPark picnicArea
        gardenPond topiary hedge flowerBed pergola gazebo gardenPath parkBench
        ornamentalPond lawn publicGarden arboretum
    """,
    "museum": """
        artGallery displayCase artifact archaeologicalExhibit fossil dinosaurSkeleton
        museumHall diorama antiqueFurniture museumExhibit historicalCostume
        marbleStatue ceramicVase museumInterior
    """,
    # Distinctive regional subjects, not inferred GPS coordinates
    "caucasusArchitecture": """
        georgianChurch armenianChurch caucasianWatchtower svanTower tbilisiBalcony
        carvedWoodenBalcony sulfurBaths georgianMonastery armenianCrossStone
        mountainVillage stoneWatchtower cliffMonastery caveChurch georgianCourtyard
    """,
    "middleEasternArchitecture": """
        pointedArch horseshoeArch mashrabiya jerusalemStone domedRoof courtyardFountain
        coveredBazaar stoneAlley ancientRamparts caravanserai hammam windcatcher
        glazedTilework arabesquePattern muqarnas
    """,
    "caucasusLandmark": """
        gergetiTrinityChurch narikalaFortress bridgeOfPeaceTbilisi motherOfGeorgia
        samebaCathedral jvariMonastery svetitskhoveliCathedral vardziaCaves
        uplistsikhe batumiAlphabetTower aliAndNinoStatue mountKazbek mountArarat
        garniTemple geghardMonastery bakuFlameTowers
    """,
    "levantLandmark": """
        domeOfTheRock westernWall churchOfTheHolySepulchre damascusGate jaffaGate
        towerOfDavid mountOfOlives gardenOfGethsemane bahaiGardensHaifa masadaFortress
        deadSeaSaltFormations petraTreasury wadiRum
    """,
    "regionalCuisine": """
        khachapuri khinkali churchkhela georgianBread mtsvadi lobio pkhali
        lavash dolma baklava falafel hummus pitaBread shawarma shakshuka
        kebabSkewers tabbouleh stuffedGrapeLeaves turkishCoffee
    """,
    "traditionalCraft": """
        caucasianCarpet kilim persianRug wovenRug enamelJewelry qvevri clayJug
        decoratedTiles copperware embroideredCloth ceramicPlatter paintedIcon
        traditionalFabric stainedGlassLamp
    """,
    # Wildlife and natural environments
    "animalBehavior": """
        birdInFlight flockOfBirds soaringBird perchedBird nestingBird preening
        courtshipDisplay birdFeedingChicks grazing huntingPrey animalDrinking
        animalSleeping grooming chasing animalPlaying migration birdsTakingOff
        herding wadingBird birdLanding feedingYoung animalSwimming
    """,
    "wildlifeSigns": """
        pawPrints animalTracks hoofprints birdNest birdEggs burrow anthill
        honeycomb beehive waspNest shedAntlers feather animalTrail woodpeckerHoles
        reptileSkin birdFootprints squirrelNest
    """,
    "animalYoung": """
        puppy kitten foal calf lamb duckling gosling chick fawn lionCub
        bearCub piglet nestling babyElephant babyMonkey babyGoat cygnet
    """,
    "wetland": """
        marsh swamp reedBed bog estuary mudflat mangrove delta tidalPool saltMarsh
        floodedForest riverbank waterMeadow peatBog floodplain
    """,
    "seaside": """
        rockyCoast pebbleBeach sandyBeach seaCliff cove tidalFlats rockPool seaArch
        seaStack cape crashingWaves coralReef sandbar tideLine seaFoam headland
    """,
    "alpineLandscape": """
        alpineLake snowfield mountainRidge glacialValley mountainTrail screeSlope
        mountainHut iceFall glacierTongue crevasse cirque mountainStream rockySummit
        mountainPlateau skiResort mountainFog
    """,
    "aridLandscape": """
        oasis dryRiverbed desertCanyon badlands saltCrust rockyDesert desertPlateau
        desertCliff desertSpring desertShrub sandstoneArch desertValley desertRoad
    """,
    "ecology": """
        litter pollution landfill recycling deforestation forestFire oilSpill
        smog plasticWaste smokestack industrialWaste drought erosion clearCut
        solarPanels windFarm airPollution pollutedWater
    """,
    "cloudscape": """
        cumulus cirrus stratus cumulonimbus lenticularCloud mammatus
        cloudBank rainClouds wispyClouds colorfulClouds seaOfClouds overcastSky
    """,
    "ice": """
        frozenLake frozenWaterfall iceCrystal snowflake snowdrift frostPatterns
        iceCave packIce iceberg meltingSnow blackIce frozenRiver hoarfrost
    """,
    "waterSports": """
        windsurfing kitesurfing paddleBoarding waterSkiing wakeboarding
        rowing whitewaterRafting diving snorkeling waterPolo jetSki sailboatRace
    """,
    "winterSports": """
        downhillSkiing crossCountrySkiing skiJumping snowshoeing sledding
        iceSkating figureSkating iceHockey snowmobile freestyleSkiing iceClimbing
    """,
    "campingGear": """
        tent sleepingBag campingStove campfire hammock hikingBoots
        trekkingPoles climbingRope carabiner hikingBackpack headlamp picnicBasket
    """,
    "baking": """
        baguette croissant loafOfBread sourdough flatbread pretzel pie muffin
        cookie donut cupcake pancakeStack waffle dough pastryShop flour
    """,
    "freshProduce": """
        apple pear grape peach cherry plum apricot pomegranate lemon orangeFruit
        fig persimmon watermelon melon strawberry raspberry blueberry blackberry
        banana kiwiFruit pineapple mango avocado tomato cucumber carrot eggplant
        pumpkin pepper onion garlic potato cabbage radish lettuce broccoli
    """,
    "spices": """
        cinnamon chiliPepper blackPepper saffron turmeric ginger starAnise cardamom
        driedHerbs spiceMarket mintLeaves basil parsley cilantro rosemary thyme
    """,
    "petCare": """
        domesticCat domesticDog petRabbit petParrot guineaPig aquariumFish
        catAndDog dogOnLeash dogCollar petCarrier catTree birdcage fishTank
    """,
    "freshwaterHabitat": """
        riverBend riverMouth rapids riverIsland gravelBar springWater riverGorge
        lakeside reservoirDam oxbowLake mountainPond creek waterMill irrigationCanal
    """,
}

# Additional candidates for existing classification heads.
EXTRA_DETAILS = {
    "bird": """
        blackHeadedGull herringGull yellowLeggedGull littleGull commonTern blackTern
        caspianTern greatCrestedGrebe littleGrebe mallard pintail shovelerDuck
        tealDuck tuftedDuck shelduck gadwall muteSwan whooperSwan greylagGoose
        egyptianGoose greatBlueHeron greyHeron purpleHeron squaccoHeron cattleEgret
        greatEgret littleEgret blackCrownedNightHeron greatWhitePelican dalmatianPelican
        glossyIbis sacredIbis whiteStork blackStork blackWingedStilt lapwing curlew
        redshank greenshank snipe ruffSandpiper turnstone oystercatcher dunlin godwit
        goldenEagle whiteTailedEagle griffonVulture beardedVulture egyptianVulture
        peregrineFalcon redKite blackKite sparrowhawk goshawk barnOwl eagleOwl littleOwl
        tawnyOwl greenWoodpecker spottedWoodpecker nuthatch treecreeper redstart
        wheatear stonechat shrike piedWagtail greatTit blueTit longTailedTit chaffinch
        greenfinch bullfinch linnet bunting skylark houseMartin barnSwallow
        houseSparrow treeSparrow ringNeckedParakeet laughingDove turtleDove
        collaredDove rockDove commonKingfisher piedKingfisher whiteThroatedKingfisher
        europeanBeeEater greenBeeEater piedCrow
    """,
    "animal": """
        redFox arcticFox goldenJackal fennecFox stripedHyena wildDog snowLeopard
        caracal serval wildcat sandCat brownBear polarBear redPanda blackBear
        europeanBadger honeyBadger pineMarten stoat polecat coati
        skunk redSquirrel groundSquirrel dormouse gerbil vole shrew mole pika
        chinchilla capuchinMonkey orangutan macaque mandrill gibbon tamarin
        gnu oryx impala springbok kudu eland waterbuck blackbuck saiga
        roeDeer fallowDeer redDeer chamois caucasianTur nubianIbex mouflon
        mountainSheep yak zebu dromedary bactrianCamel wombat wallaby possum
        echidna tapir armadillo anteater aardvark manatee humpbackWhale orca
    """,
    "fish": """
        bass bream roach pikePerch sturgeon mullet sardine anchovy herring
        barracuda morayEel grouper surgeonfish butterflyfish parrotfish triggerfish
        stonefish mantaRay hammerheadShark whaleShark reefShark
    """,
    "insect": """
        swallowtailButterfly monarchButterfly paintedLadyButterfly redAdmiral
        cabbageWhiteButterfly peacockButterfly fritillary blueButterfly brimstoneButterfly
        skipperButterfly hawkMoth lunaMoth tigerMoth silkMoth honeybee carpenterBee
        masonBee sweatBee paperWasp yellowjacket robberFly craneFly
        fruitFly horsefly blowfly laceBug stinkBug leafhopper shieldBug waterStrider
        earwig locust katydid dungBeetle groundBeetle tigerBeetle
        scarabBeetle longhornBeetle rhinocerosBeetle jewelBeetle leafBeetle soldierBeetle
        emperorDragonfly mayfly stonefly termite chrysalis cocoon larva
    """,
    "arachnid": """
        jumpingSpider wolfSpider crabSpider orbWeaver gardenSpider tarantula
        blackWidowSpider huntsmanSpider harvestman mite spiderEggSac
    """,
    "reptile": """
        seaTurtle pondTurtle softshellTurtle landTortoise agama anole sandLizard
        wallLizard greenLizard leglessLizard grassSnake waterSnake rattlesnake boaConstrictor
        beardedDragon caiman
    """,
    "amphibian": """
        fireSalamander spottedSalamander crestedNewt alpineNewt marshFrog
        greenToad commonFrog bullfrog poisonDartFrog tadpole
    """,
    "marineLife": """
        cuttlefish hermitCrab horseshoeCrab seaCucumber seaSlug
        barnacle seaSponge krill mussel oyster coralPolyp seaFan kelp
    """,
    "mollusk": "gardenSnail landSnail seaSnail clam scallop nautilus conch limpet",
    "fungus": """
        flyAgaric porcini chanterelle morel oysterMushroom puffball inkCap
        honeyFungus parasolMushroom turkeyTailFungus jellyFungus coralFungus
        shiitake bolete woodEarFungus fairyRing
    """,
    "tree": """
        spruce fir larch juniper sequoia redwood sycamore planeTree beech elm
        poplar aspen alder ashTree hornbeam lindenTree chestnutTree acacia
        baobab jacaranda ginkgo walnutTree mulberryTree figTree carobTree
        pistachioTree pomegranateTree almondTree appleTree pearTree plumTree
        apricotTree peachTree cherryTree lemonTree orangeTree datePalm coconutPalm
        bananaPlant monkeyPuzzleTree weepingWillow corkOak banyan bonsai
    """,
    "flower": """
        edelweiss gentian alpineAster saxifrage
        calendula bleedingHeart bellflower larkspur delphinium
        amaryllis callaLily daylily waterHyacinth frangipani birdOfParadiseFlower
        passionFlower poinsettia lantana fuchsiaFlower honeysuckle
        hollyhock phlox dianthus sweetPea nasturtium verbascum
        milkweed valerian chicory wildCarrot scabious knapweed
        borage chamomile periwinkle bindweed goldenrod heather salvia
        agapanthus mimulus mandevilla cleome
        waxFlower redHotPoker mockOrange spirea forsythia hawthorn
        quinceBlossom peachBlossom plumBlossom apricotBlossom citrusBlossom
        redbud jacarandaBlossom
    """,
    "botany": """
        agave aloe pricklyPear yucca echeveria sedum monstera philodendron
        rubberPlant bambooShoot horsetail nettle thistleSeed dandelionSeed
        acorn chestnut mapleLeaf oakLeaf fernFrond grapevine seaweed mossCarpet
        creepingVine pitcherPlant venusFlytrap papyrus pampasGrass cottonPlant
    """,
    "landscape": """
        savanna steppe plateau tundra oasis grassland highlands fjord peninsula
        archipelago riceTerraces rollingHills prairie ravine badlands saltLake
    """,
    "clothing": """
        hoodie cardigan trenchCoat blazer overalls leggings tracksuit tuxedo
        highHeels loafers hikingShoes turban headscarf veil
        baseballCap strawHat woolHat fedora beret leatherJacket
    """,
    "music": """
        cello bassGuitar electricGuitar acousticGuitar harp trombone clarinet
        tambourine cymbals recorderFlute synthesizer drumKit grandPiano lute oud
        mandolin banjo harmonica microphone amplifier mixingConsole sheetMusic
    """,
    "sport": """
        badminton tableTennis golf cricketMatch handball hockey archery weightlifting
        runningRace marathon sprint highJump longJump poleVault fencing judo karate
        taekwondo boxingRing skatePark mountainBiking bmx crossCountryRunning
    """,
    "vehicle": """
        pickupTruck minibus camperVan trailer offRoadVehicle sportsCar vintageCar
        convertible limousine scooter electricScooter cargoBike quadBike forklift
        snowplow garbageTruck cementTruck towTruck horseCarriage
    """,
    "architecturalDetail": """
        cornice pediment colonnade vault buttress gargoyle
        balustrade ornamentalPanel
        rosette roseWindow fresco reliefCarving decorativePlaster
        carvedDoor architrave skylight chimney weatherVane spiralStaircase
    """,
}
