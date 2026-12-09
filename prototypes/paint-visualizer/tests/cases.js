// Test photos and where a customer would click. Points are fractions
// of the image width/height, so they survive any resize. Each wall is
// painted its own colour; several points on one wall are unioned.
window.TEST_CASES = [
    { file: 'concrete-block-house-wall-arlington-ma-01.jpg', label: 'Unpainted block house wall', walls: [{ colour: 'SV-202', points: [[0.10, 0.70], [0.74, 0.78]] }] },
    { file: 'concrete-block-wall-in-muan-in-2026-1.jpg', label: 'Unpainted block boundary wall, outdoors', walls: [{ colour: 'SV-103', points: [[0.86, 0.45]] }] },
    { file: 'house-and-concrete-block-wall-in-noho-island-20260.jpg', label: 'Weathered block wall, street', walls: [{ colour: 'SV-204', points: [[0.78, 0.68]] }] },
    { file: 'house-at-nima-in-accra.jpg', label: 'Weathered render wall, Nima (Accra)', walls: [{ colour: 'SV-102', points: [[0.66, 0.74]] }] },
    { file: 'house-in-accra-2.jpg', label: 'Painted house front, Accra', walls: [{ colour: 'SV-401', points: [[0.64, 0.54]] }] },
    { file: 'old-house-in-accra.jpg', label: 'Old painted house, Accra (people in front)', walls: [{ colour: 'SV-402', points: [[0.42, 0.52]] }] },
    { file: 'two-storey-house-in-accra-2.jpg', label: 'Two-storey house + fence wall, Accra', walls: [{ colour: 'SV-204', points: [[0.33, 0.35]] }, { colour: 'SV-305', points: [[0.44, 0.52]] }] },
    { file: 'empty-wall-in-living-room.jpg', label: 'Plain living-room wall, clutter in front', walls: [{ colour: 'SV-405', points: [[0.37, 0.28]] }] },
    { file: 'empty-apartment-room-window.jpg', label: 'Wall with window and blinds', walls: [{ colour: 'SV-401', points: [[0.17, 0.70]] }] },
    { file: 'empty-apartment-room-with-corner-windows.jpg', label: 'Bright sunlit room, two walls', walls: [{ colour: 'SV-301', points: [[0.15, 0.35]] }, { colour: 'SV-204', points: [[0.79, 0.42]] }] },
    { file: 'number-three-in-a-white-room-unsplash.jpg', label: 'White wall with printed pattern', walls: [{ colour: 'SV-501', points: [[0.79, 0.36]] }] },
    { file: 'the-blue-room-flickr-rosmarie-voegtli.jpg', label: 'Painted blue walls, strong shadow', walls: [{ colour: 'SV-502', points: [[0.25, 0.18]] }, { colour: 'SV-101', points: [[0.78, 0.18]] }] },
    { file: 'kitchen-in-new-orleans-2002.jpg', label: 'Yellow kitchen, cabinets and appliances', walls: [{ colour: 'SV-303', points: [[0.33, 0.26]] }] },
    { file: 'newark-park-bedroom-with-painted-panel-wall-ozlewo.jpg', label: 'Period bedroom, painted plaster by window', walls: [{ colour: 'SV-404', points: [[0.81, 0.25]] }] },
    { file: 'copped-hall-housekeeper-s-room-epping-essex-englan.jpg', label: 'Plaster wall above brick and shelves', walls: [{ colour: 'SV-303', points: [[0.86, 0.22]] }] },
    // Two-click refinements: where one click also took the roof, a
    // Shift-click on the roof is how the customer takes it back out.
    { file: 'house-at-nima-in-accra.jpg', label: 'Nima, 2 clicks: wall + Shift-click roof', walls: [{ colour: 'SV-102', points: [[0.66, 0.74], [0.60, 0.30, 0]] }] },
    { file: 'two-storey-house-in-accra-2.jpg', label: 'Two-storey, 2 clicks: wall + Shift-click roof', walls: [{ colour: 'SV-204', points: [[0.33, 0.35], [0.45, 0.27, 0]] }, { colour: 'SV-305', points: [[0.44, 0.52]] }] },
];
