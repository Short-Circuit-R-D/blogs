> **The short answer**
> Power factor (PF) is a number between 0 and 1 that tells you how much of the current a device draws from the wall is actually used to do work.[1] A PF close to 1 means almost none is wasted. A low PF means the device pulls extra current that does no useful work, and the wires, transformers and power stations upstream have to carry it anyway.

## Real power, apparent power, and the glass of foam

Picture a glass of a fizzy drink. The liquid is what you actually drink. The foam on top takes up space in the glass, but you can’t drink it. Electricity behaves in a similar way.

- **Real power (watts, W)** is the liquid: the energy that becomes light, heat or motion.
- **Apparent power (volt-amperes, VA)** is the whole glass: the voltage multiplied by the current the device draws.[1]
- **Power factor** is how much of the glass is drink: PF = real power ÷ apparent power.

The foam analogy is a popular way to describe it, and engineers use the same idea when they talk about reactive power doing no useful work.[2]

![Figure 1](articles/figure-1-e275dd65.webp "Figure 1. The power triangle. The smaller the angle φ, the closer real power gets to apparent power, and the closer PF gets to 1. The cos φ form applies when the current is a clean sine wave."){width=80}

## Two reasons a device can have a low power factor

1. **Timing (phase shift).** Motors and coils draw current slightly “late” compared with the voltage. This is the classic cause of low PF in factories.
2. **Shape (distortion).** This is the one that matters for LED drivers. An LED driver first converts the AC from the wall into DC. A basic design does this by charging a capacitor, which only takes current in short bursts at the peak of each wave. The voltage is a smooth sine wave, but the current looks like sharp spikes.[2] Those spikes carry harmonics, and the total harmonic distortion (THD) pushes the power factor down.

```
PF = cos φ ÷ √(1 + THD²)
```

*THD is expressed here as a fraction (for example, 0.3 for 30%). The more distorted the current, the lower the PF.[2]*

![Figure 2](articles/figure-2-6fcdd733.webp "Figure 2. A driver without correction draws current in narrow spikes. A driver with power factor correction (PFC) draws a smooth current that follows the voltage."){width=80}

## Why a high PF matters

For the same useful power, a low-PF device has to draw more current. In practice a PF above 0.9 is generally expected to keep network losses low.[1] Here is a simple example for a 50 W driver on a 220 V supply, using I = P ÷ (V × PF):

![Figure 3](articles/figure-3-46312497.webp "Figure 3. The same light output can need almost twice the current when PF is low."){width=80}

More current means more heat in cables, more load on transformers, and a smaller number of lights that one circuit can safely carry. The extra current is not “used up” by your light, but every part of the network between the power station and your driver still has to handle it.

## Who actually pays for a low power factor?

> **An honest note for homeowners**
> A driver with PF correction does not automatically make your home meter spin slower. Your meter counts real energy (kWh), and correction mainly reduces the current and distortion on the network, not the energy your lamp converts into light.[2] The savings from a better driver come mostly from efficiency and lifetime, not from PF alone.

Where PF directly affects money is in larger installations. Research published in *IEEE Transactions on Power Delivery* describes how Egyptian utilities apply a penalty to customers with contracted loads above 500 kW when their average power factor falls below 0.9, and give a bonus above 0.92.[3] The regulator’s published tariff prices are also stated on the basis of a power factor of 0.92.[4] Rules and brackets change, so check the current tariff for your own contract.

For shops, offices, factories and any project with many fixtures, low-PF drivers also mean thicker cables, larger breakers and more voltage drop. That is why designers and contractors ask for the PF value in the datasheet.

## Standards that push the industry toward correction

Lighting equipment is classified separately in the international harmonics standard IEC 61000-3-2, which limits the harmonic currents a product may inject into the supply.[5] Power supplies with PFC reshape the input current so that it is drawn through most of the AC cycle, which is how many lighting products stay within the limits.[6] Very low-power products are treated differently: the 2018 edition added a threshold of 5 W below which no limits apply to lighting.[5]

## A buyer’s checklist

| Question to ask | Why it matters |
| --- | --- |
| What is the PF at full load? | A value of 0.9 or higher is the usual benchmark for good drivers.[1] |
| What is the PF when the light is dimmed? | PF can change with the load, so a single number on the box may not describe real use.[6] |
| Is the THD stated? | THD and PF are linked, and a low THD figure supports a high PF. |
| Is there a test report or certificate? | A printed number is a claim. A report is evidence. |
| How many fixtures per circuit? | With low PF you can run fewer of them before the breaker trips. |

## Common myths

- **“High PF means high efficiency.”** Not exactly. PF describes how the driver loads the supply, while efficiency describes how much input power reaches the LEDs. A good driver should score well on both.
- **“PF 1.0 is required.”** Not at all. For most real products, 0.9 and above is a sensible target.[1]
- **“PF correction lowers my home bill.”** As explained above, not directly.

## Key takeaways

1. PF = real power ÷ apparent power, a number from 0 to 1.
2. In LED drivers, low PF mostly comes from spiky, distorted current.
3. High PF means lower current, less heat in the wiring and fewer problems for the network.
4. Large installations are where PF has a direct cost, so ask for the number and the evidence behind it.

[References]
- [L. Pellegrini, “A Deeper Understanding of Power Factor,” EEPower, 1 May 2020.](https://eepower.com/technical-articles/a-deeper-understanding-of-power-factor/)
- [RECOM, “AC/DC Book of Knowledge, Chapter 3: Apparent, Reactive and Active Power.”](https://recom-power.com/en/acdc-bok-chapter3-power.html)
- [M. M. Abdel Aziz, E. E. Abou El-Zahab and A. F. Zobaa, “Power Factor and Your Electrical Utility Bill in Egypt,” IEEE Transactions on Power Delivery, vol. 18, no. 4, 2003.](https://bura.brunel.ac.uk/bitstream/2438/4880/1/Fulltext.pdf)
- [EgyptERA, Electricity Tariff, 1/1/2024 to 31/7/2024.](https://egyptera.org/en/Tarrif2024N.aspx)
- [IEC 61000-3-2:2018, Limits for harmonic current emissions (equipment input current ≤ 16 A per phase).](https://webstore.iec.ch/en/publication/28164)
- [Advanced Energy, “Understanding LED Lighting Current Harmonics for EN61000-3-2.”](https://www.advancedenergy.com/de-de/about/news/blog/understanding-led-lighting-current-harmonics-for-en61000-3-2)

*This article is for general information. Work on mains-powered equipment should only be done by qualified people, with the supply isolated. Figures 1 to 3 are illustrations; the current values in Figure 3 are calculated from I = P ÷ (V × PF).*
