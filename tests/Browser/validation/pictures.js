// A picture of one colour, drawn here: the scripts carry no photograph of anybody's goods.
const { deflateSync, crc32 } = require('zlib');

const picture = (side = 600, [red, green, blue] = [122, 31, 43]) => {
    const chunk = (name, body) => {
        const said = Buffer.concat([Buffer.from(name), body]);
        const [length, sum] = [Buffer.alloc(4), Buffer.alloc(4)];
        length.writeUInt32BE(body.length);
        sum.writeUInt32BE(crc32(said));

        return Buffer.concat([length, said, sum]);
    };
    const head = Buffer.alloc(13);
    head.writeUInt32BE(side, 0);
    head.writeUInt32BE(side, 4);
    head.set([8, 2], 8);
    const row = Buffer.concat([Buffer.from([0]), Buffer.concat(Array(side).fill(Buffer.from([red, green, blue])))]);

    return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', head), chunk('IDAT', deflateSync(Buffer.concat(Array(side).fill(row)))), chunk('IEND', Buffer.alloc(0))]);
};

module.exports = { picture };
