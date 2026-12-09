// Ground-truth specification for the evaluation set.
//
// For every test photo this lists, per wall the test case paints, the
// points that define the true wall: `pos` on the wall, `neg` on things
// that are not (windows, trim, furniture, roofs, floors). SAM 3, the
// largest model, turns them into the reference outline; each outline
// was then checked by eye (tests/eval/review/). `ignore` rectangles
// cover genuinely ambiguous surfaces (a second wall the test did not
// ask for, a recess painted another colour): pixels there count neither
// for nor against a method. All coordinates are fractions of the image.
//
// Where SAM 3 itself could not produce a clean outline (block texture,
// a printed pattern, a heavily weathered wall), the wall is drawn by
// hand instead: `poly` polygons are wall, `cut` polygons are taken out.
window.GT_SPEC = {
    'concrete-block-house-wall-arlington-ma-01.jpg': {
        walls: [{
            poly: [
                [[0.115, 0.10], [0.22, 0.10], [0.3, 0.165], [0.45, 0.235], [0.497, 0.27], [0.497, 0.885], [0.115, 0.875]],
                [[0.497, 0.27], [0.6, 0.205], [0.7, 0.13], [0.8, 0.07], [0.835, 0.05], [0.835, 0.855], [0.497, 0.885]],
            ],
            cut: [
                [[0.245, 0.165], [0.41, 0.17], [0.405, 0.775], [0.245, 0.765]],
                [[0.52, 0.195], [0.76, 0.09], [0.765, 0.70], [0.525, 0.775]],
            ],
        }],
        // Side faces cut off by the frame edges.
        ignore: [[0, 0, 0.115, 1], [0.835, 0, 1, 1]],
    },
    'concrete-block-wall-in-muan-in-2026-1.jpg': {
        walls: [{ pos: [[0.85, 0.45], [0.65, 0.35], [0.55, 0.55], [0.42, 0.6], [0.75, 0.7]], neg: [[0.6, 0.9], [0.2, 0.65], [0.5, 0.2]] }],
        ignore: [],
    },
    'house-and-concrete-block-wall-in-noho-island-20260.jpg': {
        walls: [{ pos: [[0.3, 0.65], [0.45, 0.7], [0.7, 0.65], [0.9, 0.68], [0.62, 0.85]], neg: [[0.53, 0.7], [0.27, 0.72], [0.6, 0.45], [0.2, 0.85]] }],
        ignore: [],
    },
    'house-at-nima-in-accra.jpg': {
        walls: [{
            poly: [[[0.115, 0.48], [0.3, 0.45], [0.45, 0.42], [0.6, 0.37], [0.8, 0.33], [1.0, 0.3], [1.0, 1.0], [0.55, 1.0], [0.42, 0.92], [0.25, 0.8], [0.115, 0.70]]],
            cut: [[[0.163, 0.49], [0.2, 0.49], [0.2, 0.66], [0.163, 0.66]]],
        }],
        ignore: [],
    },
    'house-in-accra-2.jpg': {
        walls: [{ pos: [[0.64, 0.54], [0.8, 0.52], [0.25, 0.55], [0.47, 0.55], [0.3, 0.52]], neg: [[0.5, 0.48], [0.65, 0.63], [0.53, 0.56], [0.22, 0.6], [0.39, 0.56], [0.51, 0.6], [0.05, 0.56]] }],
        ignore: [],
    },
    'old-house-in-accra.jpg': {
        walls: [{ pos: [[0.42, 0.52], [0.2, 0.35], [0.25, 0.55], [0.6, 0.5], [0.62, 0.3], [0.05, 0.32]], neg: [[0.4, 0.38], [0.1, 0.42], [0.42, 0.58], [0.67, 0.5], [0.1, 0.5], [0.51, 0.64], [0.67, 0.43], [0.3, 0.2], [0.4, 0.8]] }],
        ignore: [],
    },
    'two-storey-house-in-accra-2.jpg': {
        walls: [
            { pos: [[0.33, 0.35], [0.26, 0.38], [0.65, 0.37], [0.44, 0.32], [0.66, 0.41], [0.64, 0.47], [0.38, 0.33]], neg: [[0.4, 0.25], [0.27, 0.38], [0.41, 0.36], [0.53, 0.42], [0.54, 0.37], [0.4, 0.47]] },
            {
                pos: [[0.44, 0.52], [0.1, 0.52], [0.25, 0.6], [0.83, 0.6], [0.15, 0.61], [0.5, 0.61], [0.05, 0.53], [0.58, 0.53], [0.93, 0.58]], neg: [[0.65, 0.57], [0.4, 0.47], [0.3, 0.64], [0.2, 0.56]],
                // SAM 3 takes the brown gate in with the wall; it is not wall.
                cut: [[[0.565, 0.5], [0.755, 0.5], [0.755, 0.67], [0.565, 0.67]]],
            },
        ],
        // The blue recess is a different paint on the same house; the
        // railings between the fence wall's bands are painted metal with
        // grass behind, neither clearly "wall" nor not.
        ignore: [[0.45, 0.29, 0.62, 0.4], [0.0, 0.545, 0.56, 0.605], [0.77, 0.55, 0.95, 0.605]],
    },
    'empty-wall-in-living-room.jpg': {
        walls: [{ pos: [[0.5, 0.3], [0.3, 0.6], [0.8, 0.6], [0.65, 0.7], [0.27, 0.1]], neg: [[0.44, 0.72], [0.1, 0.3], [0.95, 0.3], [0.535, 0.675], [0.25, 0.75]] }],
        ignore: [],
    },
    'empty-apartment-room-window.jpg': {
        walls: [{ pos: [[0.8, 0.5], [0.2, 0.8], [0.05, 0.3], [0.65, 0.05], [0.5, 0.95]], neg: [[0.35, 0.3], [0.39, 0.83]] }],
        ignore: [],
    },
    'empty-apartment-room-with-corner-windows.jpg': {
        walls: [
            { pos: [[0.15, 0.35], [0.2, 0.65], [0.05, 0.1], [0.3, 0.2]], neg: [[0.42, 0.3], [0.3, 0.85]] },
            { pos: [[0.79, 0.42], [0.6, 0.55], [0.9, 0.2], [0.53, 0.3], [0.85, 0.65]], neg: [[0.66, 0.25], [0.7, 0.85]] },
        ],
        // The narrow wall panel holding the tall window, between the two.
        ignore: [[0.37, 0.0, 0.5, 0.65]],
    },
    'number-three-in-a-white-room-unsplash.jpg': {
        // The printed "3" is on the wall: painting the wall covers it.
        walls: [{ poly: [[[0.137, 0.225], [1.0, 0.165], [1.0, 0.68], [0.137, 0.655]]] }],
        ignore: [],
    },
    'the-blue-room-flickr-rosmarie-voegtli.jpg': {
        walls: [
            { pos: [[0.25, 0.18], [0.1, 0.4], [0.45, 0.05], [0.4, 0.4]], neg: [[0.57, 0.3], [0.3, 0.52]] },
            { pos: [[0.78, 0.18], [0.7, 0.45], [0.75, 0.62], [0.65, 0.3]], neg: [[0.7, 0.69], [0.57, 0.2], [0.98, 0.4], [0.7, 0.88]] },
        ],
        // The wall below the ledge on the left: same plane as the right
        // wall or not is unclear from the photo.
        ignore: [[0.0, 0.5, 0.58, 0.82]],
    },
    'kitchen-in-new-orleans-2002.jpg': {
        walls: [{ pos: [[0.33, 0.26], [0.4, 0.5], [0.05, 0.65], [0.3, 0.55], [0.55, 0.3]], neg: [[0.1, 0.4], [0.25, 0.4], [0.1, 0.27], [0.42, 0.7], [0.51, 0.24], [0.57, 0.45], [0.4, 0.08]] }],
        // The second yellow wall, right of the corner: not asked for.
        ignore: [[0.6, 0.15, 0.84, 0.75]],
    },
    'newark-park-bedroom-with-painted-panel-wall-ozlewo.jpg': {
        walls: [{ pos: [[0.81, 0.25], [0.8, 0.4], [0.82, 0.15]], neg: [[0.76, 0.3], [0.76, 0.4], [0.87, 0.3], [0.8, 0.55], [0.72, 0.3]] }],
        ignore: [],
    },
    'copped-hall-housekeeper-s-room-epping-essex-englan.jpg': {
        walls: [{ pos: [[0.86, 0.22], [0.65, 0.3], [0.98, 0.6], [0.72, 0.25]], neg: [[0.68, 0.5], [0.86, 0.5], [0.63, 0.23], [0.8, 0.08], [0.7, 0.85]] }],
        // The back wall's plaster above the brick: a different wall.
        ignore: [[0.0, 0.0, 0.56, 0.33]],
    },
};
